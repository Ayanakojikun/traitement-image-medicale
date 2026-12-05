"""
Module 8: Reconstruction 3D
Implémentation:
- Empilement slices DICOM
- Construction volume voxelisé
- Interpolation
- Volume rendering
- Surface rendering (Marching Cubes)
"""

import numpy as np
import matplotlib.pyplot as plt
from typing import Tuple, Optional


class Reconstruction3D:
    """Reconstruction et visualisation 3D de volumes médicaux"""
    
    @staticmethod
    def build_volume(slices: list, spacing: Tuple[float, float, float] = (1.0, 1.0, 1.0)) -> np.ndarray:
        """
        Construit un volume 3D à partir de slices 2D
        
        Args:
            slices: Liste d'images 2D (numpy arrays)
            spacing: Espacement entre voxels (z, y, x)
            
        Returns:
            Volume 3D
        """
        # Empilement des slices
        volume = np.stack(slices, axis=0)
        
        return volume
    
    @staticmethod
    def interpolate_volume(volume: np.ndarray, factor: int = 2) -> np.ndarray:
        """
        Interpole le volume pour augmenter la résolution
        
        Args:
            volume: Volume 3D
            factor: Facteur d'interpolation
            
        Returns:
            Volume interpolé
        """
        from scipy.ndimage import zoom
        
        # Interpolation trilinéaire
        interpolated = zoom(volume, (factor, factor, factor), order=1)
        
        return interpolated
    
    @staticmethod
    def volume_rendering_matplotlib(volume: np.ndarray, threshold: Optional[float] = None,
                                   cmap: str = 'gray', alpha: float = 0.3):
        """
        Volume rendering simple avec matplotlib
        
        Args:
            volume: Volume 3D
            threshold: Seuil pour affichage
            cmap: Colormap
            alpha: Transparence
        """
        fig = plt.figure(figsize=(12, 10))
        ax = fig.add_subplot(111, projection='3d')
        
        # Sous-échantillonnage pour performance
        step = max(1, volume.shape[0] // 50)
        
        if threshold is None:
            threshold = volume.mean()
        
        # Extraction points au-dessus du seuil
        z, y, x = np.where(volume[::step, ::step, ::step] > threshold)
        
        # Valeurs d'intensité
        values = volume[::step, ::step, ::step][z, y, x]
        
        # Affichage scatter 3D
        scatter = ax.scatter(x, y, z, c=values, cmap=cmap, 
                           alpha=alpha, s=1, marker='.')
        
        ax.set_xlabel('X')
        ax.set_ylabel('Y')
        ax.set_zlabel('Z')
        ax.set_title('Volume Rendering')
        
        plt.colorbar(scatter, ax=ax, label='Intensité')
        plt.show()
    
    @staticmethod
    def surface_rendering_marching_cubes(volume: np.ndarray, 
                                        threshold: Optional[float] = None,
                                        spacing: Tuple[float, float, float] = (1.0, 1.0, 1.0)):
        """
        Surface rendering avec algorithme Marching Cubes
        
        Args:
            volume: Volume 3D
            threshold: Seuil d'isosurface
            spacing: Espacement entre voxels
        """
        from skimage import measure
        
        if threshold is None:
            threshold = volume.mean()
        
        # Marching Cubes
        verts, faces, normals, values = measure.marching_cubes(
            volume, level=threshold, spacing=spacing
        )
        
        # Visualisation avec matplotlib
        fig = plt.figure(figsize=(12, 10))
        ax = fig.add_subplot(111, projection='3d')
        
        # Affichage mesh
        mesh = ax.plot_trisurf(verts[:, 0], verts[:, 1], faces, verts[:, 2],
                              cmap='viridis', lw=0.1, alpha=0.8)
        
        ax.set_xlabel('X')
        ax.set_ylabel('Y')
        ax.set_zlabel('Z')
        ax.set_title('Surface Rendering (Marching Cubes)')
        
        plt.colorbar(mesh, ax=ax, label='Z')
        plt.show()
        
        return verts, faces, normals
    
    @staticmethod
    def volume_rendering_pyvista(volume: np.ndarray, 
                                 spacing: Tuple[float, float, float] = (1.0, 1.0, 1.0),
                                 opacity: str = 'linear'):
        """
        Volume rendering interactif avec PyVista
        
        Args:
            volume: Volume 3D
            spacing: Espacement entre voxels
            opacity: Type d'opacité ('linear', 'sigmoid', etc.)
        """
        import pyvista as pv  # optionnel : rendu 3D interactif (VTK)
        # Créer grid PyVista
        grid = pv.ImageData()
        grid.dimensions = np.array(volume.shape) + 1
        grid.spacing = spacing
        grid.cell_data["values"] = volume.flatten(order="F")
        
        # Visualisation
        plotter = pv.Plotter()
        plotter.add_volume(grid, cmap="bone", opacity=opacity)
        plotter.add_axes()
        plotter.show_grid()
        plotter.show()
    
    @staticmethod
    def surface_rendering_pyvista(volume: np.ndarray, 
                                  threshold: Optional[float] = None,
                                  spacing: Tuple[float, float, float] = (1.0, 1.0, 1.0),
                                  color: str = 'tan', opacity: float = 1.0):
        """
        Surface rendering interactif avec PyVista
        
        Args:
            volume: Volume 3D
            threshold: Seuil d'isosurface
            spacing: Espacement entre voxels
            color: Couleur de la surface
            opacity: Opacité
        """
        import pyvista as pv  # optionnel : rendu 3D interactif (VTK)
        from skimage import measure
        
        if threshold is None:
            threshold = volume.mean()
        
        # Marching Cubes
        verts, faces, normals, values = measure.marching_cubes(
            volume, level=threshold, spacing=spacing
        )
        
        # Créer mesh PyVista
        faces_pv = np.hstack([[3] + list(face) for face in faces])
        mesh = pv.PolyData(verts, faces_pv)
        
        # Visualisation
        plotter = pv.Plotter()
        plotter.add_mesh(mesh, color=color, opacity=opacity, smooth_shading=True)
        plotter.add_axes()
        plotter.show_grid()
        plotter.show()
    
    @staticmethod
    def multi_planar_reconstruction(volume: np.ndarray, 
                                   slice_axial: int = None,
                                   slice_sagittal: int = None,
                                   slice_coronal: int = None):
        """
        Reconstruction multi-planaire (MPR)
        Affiche les 3 plans orthogonaux
        
        Args:
            volume: Volume 3D
            slice_axial: Index slice axiale (z)
            slice_sagittal: Index slice sagittale (x)
            slice_coronal: Index slice coronale (y)
        """
        # Indices par défaut (milieu du volume)
        if slice_axial is None:
            slice_axial = volume.shape[0] // 2
        if slice_sagittal is None:
            slice_sagittal = volume.shape[2] // 2
        if slice_coronal is None:
            slice_coronal = volume.shape[1] // 2
        
        # Extraction plans
        axial = volume[slice_axial, :, :]
        sagittal = volume[:, :, slice_sagittal]
        coronal = volume[:, slice_coronal, :]
        
        # Visualisation
        fig, axes = plt.subplots(1, 3, figsize=(15, 5))
        
        axes[0].imshow(axial, cmap='gray', origin='lower')
        axes[0].set_title(f'Plan Axial (z={slice_axial})')
        axes[0].axis('off')
        
        axes[1].imshow(sagittal.T, cmap='gray', origin='lower')
        axes[1].set_title(f'Plan Sagittal (x={slice_sagittal})')
        axes[1].axis('off')
        
        axes[2].imshow(coronal.T, cmap='gray', origin='lower')
        axes[2].set_title(f'Plan Coronal (y={slice_coronal})')
        axes[2].axis('off')
        
        plt.tight_layout()
        plt.show()
    
    @staticmethod
    def maximum_intensity_projection(volume: np.ndarray, axis: int = 0) -> np.ndarray:
        """
        Maximum Intensity Projection (MIP)
        
        Args:
            volume: Volume 3D
            axis: Axe de projection (0=z, 1=y, 2=x)
            
        Returns:
            Image MIP 2D
        """
        mip = np.max(volume, axis=axis)
        return mip
    
    @staticmethod
    def minimum_intensity_projection(volume: np.ndarray, axis: int = 0) -> np.ndarray:
        """
        Minimum Intensity Projection (MinIP)
        
        Args:
            volume: Volume 3D
            axis: Axe de projection
            
        Returns:
            Image MinIP 2D
        """
        minip = np.min(volume, axis=axis)
        return minip
    
    @staticmethod
    def average_intensity_projection(volume: np.ndarray, axis: int = 0) -> np.ndarray:
        """
        Average Intensity Projection (AIP)
        
        Args:
            volume: Volume 3D
            axis: Axe de projection
            
        Returns:
            Image AIP 2D
        """
        aip = np.mean(volume, axis=axis)
        return aip


# Exemple d'utilisation
if __name__ == "__main__":
    # Créer volume test (sphère)
    size = 100
    center = size // 2
    radius = 30
    
    x, y, z = np.ogrid[:size, :size, :size]
    distance = np.sqrt((x - center)**2 + (y - center)**2 + (z - center)**2)
    volume = (distance <= radius).astype(np.float32) * 255
    
    # Ajouter du bruit
    volume += np.random.normal(0, 10, volume.shape)
    volume = np.clip(volume, 0, 255)
    
    # MPR
    Reconstruction3D.multi_planar_reconstruction(volume)
    
    # MIP
    mip = Reconstruction3D.maximum_intensity_projection(volume, axis=0)
    plt.figure(figsize=(8, 8))
    plt.imshow(mip, cmap='gray')
    plt.title('Maximum Intensity Projection')
    plt.axis('off')
    plt.show()
