"""Tests de bout en bout des modules de traitement sur une coupe CT anonymisée."""
from pathlib import Path

import numpy as np
import pytest

from src.compression import ImageCompression
from src.dicom_loader import DICOMLoader
from src.edge_detection import EdgeDetection
from src.histogram_ops import HistogramOperations
from src.morphology import MorphologicalOperations
from src.reconstruction_3d import Reconstruction3D
from src.segmentation import Segmentation
from src.spatial_filters import SpatialFilters

SAMPLE = Path(__file__).resolve().parent.parent / "samples" / "ct_anonymise.dcm"


@pytest.fixture(scope="module")
def ct():
    image, metadata = DICOMLoader.load_dicom(str(SAMPLE))
    return image, metadata


@pytest.fixture(scope="module")
def small(ct):
    image = ct[0][::4, ::4]
    return ((image - image.min()) / (image.max() - image.min()) * 255).astype(np.uint8)


def test_chargement_et_anonymisation(ct):
    image, metadata = ct
    assert image.ndim == 2 and image.size > 0
    assert metadata["Modality"] == "CT"
    assert "Anonymized" in metadata["PatientName"]


def test_histogramme(small):
    eq = HistogramOperations.equalize_histogram(small)
    assert eq.shape == small.shape and eq.dtype == np.uint8
    assert eq.max() == 255
    hist, _ = HistogramOperations.compute_histogram(small)
    assert hist.sum() == small.size


def test_filtres(small):
    g = SpatialFilters.apply_filter(small, SpatialFilters.gaussian_filter(5, 1.0))
    m = SpatialFilters.median_filter(small, 3)
    assert g.shape == m.shape == small.shape
    assert np.std(g) <= np.std(small.astype(float)) + 1e-6   # un flou ne crée pas de contraste


def test_contours(small):
    edges = EdgeDetection.canny_edge_detection(small)
    assert edges.shape == small.shape
    assert 0 < np.count_nonzero(edges) < edges.size


def test_morphologie_erosion_dilatation(small):
    _, binary = Segmentation.otsu_threshold(small)
    se = MorphologicalOperations.get_structuring_element(4, 3)
    eroded = MorphologicalOperations.erosion(binary, se)
    dilated = MorphologicalOperations.dilation(binary, se)
    assert np.count_nonzero(eroded) <= np.count_nonzero(binary) <= np.count_nonzero(dilated)


def test_segmentation(small):
    threshold, binary = Segmentation.otsu_threshold(small)
    assert 0 < threshold < 255
    assert set(np.unique(binary)) <= {0, 255, 1}
    labels, _ = Segmentation.kmeans_segmentation(small, 3)
    assert len(np.unique(labels)) <= 3


def test_projections(small):
    volume = np.stack([small, small // 2, small // 4]).astype(float)
    assert np.array_equal(Reconstruction3D.maximum_intensity_projection(volume, 0), volume[0])
    assert np.array_equal(Reconstruction3D.minimum_intensity_projection(volume, 0), volume[2])


def test_compression_qualite(small):
    blocks, shape = ImageCompression.compress_image(small, 90)
    restored = ImageCompression.decompress_image(blocks, shape, 90)
    assert restored.shape == small.shape
    assert ImageCompression.calculate_psnr(small, restored) > 30
