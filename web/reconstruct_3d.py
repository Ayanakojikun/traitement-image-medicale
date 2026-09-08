#!/usr/bin/env python3
"""
reconstruct_3d.py – 3D reconstruction from Orthanc DICOM frames.

Usage:
    python reconstruct_3d.py --instance_id <id> [--spacing 7.0]
                             [--threshold 300] [--mode mip|surface|volume]
                             [--output_dir ./]
"""

import argparse
import json
import os
import sys
import io
import urllib.request
import urllib.error

import numpy as np
from scipy import ndimage
from PIL import Image, ImageDraw

ORTHANC_BASE = "http://localhost:8042"


# ── Helpers ────────────────────────────────────────────────────────────────

def orthanc_get_json(path: str) -> dict:
    url = ORTHANC_BASE + path
    with urllib.request.urlopen(url, timeout=30) as resp:
        return json.loads(resp.read().decode("utf-8"))


def orthanc_get_png(path: str) -> np.ndarray:
    """Fetch a rendered PNG from Orthanc and return as a grayscale numpy array."""
    url = ORTHANC_BASE + path
    with urllib.request.urlopen(url, timeout=30) as resp:
        data = resp.read()
    img = Image.open(io.BytesIO(data)).convert("L")
    return np.array(img, dtype=np.float32)


# ── Volume builder ─────────────────────────────────────────────────────────

def build_volume(instance_id: str, num_frames: int) -> np.ndarray:
    """Fetch all frames and stack into a 3-D array (frames × rows × cols)."""
    frames = []
    for n in range(num_frames):
        path = f"/instances/{instance_id}/frames/{n}/rendered"
        arr = orthanc_get_png(path)
        frames.append(arr)
    volume = np.stack(frames, axis=0)  # shape: (F, H, W)
    return volume


# ── Rendering modes ────────────────────────────────────────────────────────

def render_mip(volume: np.ndarray) -> Image.Image:
    """Maximum Intensity Projection along the Z (frame) axis."""
    mip = np.max(volume, axis=0)
    mip_norm = np.clip(mip, 0, 255).astype(np.uint8)
    return Image.fromarray(mip_norm, mode="L").convert("RGB")


def render_surface(volume: np.ndarray, threshold: float) -> Image.Image:
    """
    Simulated surface rendering via per-slice thresholding + contour detection.
    Draws contours on a composite image (MIP background + contour overlay).
    """
    # Background: MIP
    mip = np.max(volume, axis=0)
    mip_norm = np.clip(mip, 0, 255).astype(np.uint8)
    composite = Image.fromarray(mip_norm, mode="L").convert("RGB")
    draw = ImageDraw.Draw(composite)

    h, w = mip.shape

    # For each frame, threshold and find contour pixels via erosion
    for frame_arr in volume:
        binary = (frame_arr >= threshold).astype(np.uint8)
        if binary.sum() == 0:
            continue
        # Contour = binary XOR eroded(binary)
        eroded = ndimage.binary_erosion(binary).astype(np.uint8)
        contour = binary - eroded
        ys, xs = np.where(contour > 0)
        for x, y in zip(xs, ys):
            # Draw a small cyan dot for each contour pixel
            draw.point((int(x), int(y)), fill=(0, 220, 220))

    return composite


def render_volume(volume: np.ndarray) -> Image.Image:
    """
    Multi-planar reconstruction: axial, coronal, sagittal projections
    arranged in a 2×2 grid.
    """
    F, H, W = volume.shape

    # Projections (MIP along each axis)
    axial    = np.max(volume, axis=0)                    # H × W
    coronal  = np.max(volume, axis=1)                    # F × W
    sagittal = np.max(volume, axis=2)                    # F × H

    def norm(arr: np.ndarray) -> np.ndarray:
        mn, mx = arr.min(), arr.max()
        if mx == mn:
            return np.zeros_like(arr, dtype=np.uint8)
        return ((arr - mn) / (mx - mn) * 255).astype(np.uint8)

    axial_img    = Image.fromarray(norm(axial),    mode="L").convert("RGB")
    coronal_img  = Image.fromarray(norm(coronal),  mode="L").convert("RGB")
    sagittal_img = Image.fromarray(norm(sagittal), mode="L").convert("RGB")

    # Resize all to the same cell size for the grid
    cell_w = max(W, F)
    cell_h = max(H, F)
    cell_size = (cell_w, cell_h)

    axial_img    = axial_img.resize(cell_size,    Image.LANCZOS)
    coronal_img  = coronal_img.resize(cell_size,  Image.LANCZOS)
    sagittal_img = sagittal_img.resize(cell_size, Image.LANCZOS)

    # 2×2 grid (bottom-right cell is blank / info)
    grid_w = cell_w * 2 + 10
    grid_h = cell_h * 2 + 10
    grid = Image.new("RGB", (grid_w, grid_h), color=(20, 20, 20))

    grid.paste(axial_img,    (0,              0))
    grid.paste(coronal_img,  (cell_w + 10,    0))
    grid.paste(sagittal_img, (0,              cell_h + 10))

    # Label each quadrant
    draw = ImageDraw.Draw(grid)
    draw.text((4, 4),                       "Axial",    fill=(102, 126, 234))
    draw.text((cell_w + 14, 4),             "Coronal",  fill=(102, 126, 234))
    draw.text((4, cell_h + 14),             "Sagittal", fill=(102, 126, 234))
    draw.text((cell_w + 14, cell_h + 14),   "3D Info",  fill=(102, 126, 234))

    return grid


# ── Main ───────────────────────────────────────────────────────────────────

def main():
    parser = argparse.ArgumentParser(description="3D reconstruction from Orthanc frames")
    parser.add_argument("--instance_id", required=True,  help="Orthanc instance UUID")
    parser.add_argument("--spacing",     type=float, default=7.0,   help="Voxel spacing (mm)")
    parser.add_argument("--threshold",   type=float, default=300.0, help="Segmentation threshold (0-1000)")
    parser.add_argument("--mode",        choices=["mip", "surface", "volume"], default="mip")
    parser.add_argument("--output_dir",  default="./", help="Directory for output files")
    args = parser.parse_args()

    instance_id = args.instance_id
    spacing     = args.spacing
    threshold   = args.threshold
    mode        = args.mode
    output_dir  = args.output_dir

    try:
        # 1. Get NumberOfFrames from simplified-tags
        tags = orthanc_get_json(f"/instances/{instance_id}/simplified-tags")
        num_frames = int(tags.get("NumberOfFrames", 1))

        # 2. Build 3-D volume
        volume = build_volume(instance_id, num_frames)

        # 3. Trilinear interpolation to normalize voxel spacing
        #    We zoom along the frame axis so that inter-slice distance ≈ in-plane pixel size.
        #    Assume in-plane pixel size = 1 unit; spacing factor = spacing / 1.0
        zoom_factor = (spacing / 1.0, 1.0, 1.0)
        volume = ndimage.zoom(volume, zoom_factor, order=1)  # order=1 → trilinear

        # 4. Render
        os.makedirs(output_dir, exist_ok=True)
        short_id = instance_id[:8]

        if mode == "mip":
            img = render_mip(volume)
        elif mode == "surface":
            img = render_surface(volume, threshold)
        else:  # volume
            img = render_volume(volume)

        # 5. Save PNG
        out_png  = os.path.join(output_dir, f"reconstruction_{mode}_{short_id}.png")
        out_json = os.path.join(output_dir, f"volume_info_{short_id}.json")

        img.save(out_png)

        # 6. Save metadata JSON with Base64-encoded voxel data
        volume_norm = ((volume - volume.min()) / (volume.max() - volume.min() + 1e-8) * 255).astype(np.uint8)
        
        # Only include full voxel data for smaller volumes (< 50MB when encoded)
        import base64
        voxel_bytes = volume_norm.tobytes()
        if len(voxel_bytes) > 50_000_000:
            # Too large - provide shape only, slices will be generated on-demand
            voxel_data_b64 = None
        else:
            voxel_data_b64 = base64.b64encode(voxel_bytes).decode('ascii')
        
        info = {
            "instance_id": instance_id,
            "shape":       list(volume.shape),
            "spacing":     spacing,
            "threshold":   threshold,
            "mode":        mode,
            "frames":      num_frames,
            "min_value":   float(volume.min()),
            "max_value":   float(volume.max()),
            "voxel_data_b64": voxel_data_b64,  # Base64-encoded uint8 bytes, or null if too large
        }
        with open(out_json, "w", encoding="utf-8") as f:
            json.dump(info, f, indent=2)

        # 7. Print result
        result = {
            "success":     True,
            "output_file": out_png,
            "info_file":   out_json,
            "frames":      num_frames,
            "shape":       list(volume.shape),
        }
        print(json.dumps(result))

    except Exception as exc:
        print(json.dumps({"success": False, "error": str(exc)}))
        sys.exit(1)


if __name__ == "__main__":
    main()
