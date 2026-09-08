"""
Module 3: Modification des niveaux de gris
Implémentation:
- Normalisation d'histogramme (transformation affine)
- Égalisation d'histogramme
- Comparaisons visuelles

Formule normalisation:
f_trans(x,y) = (f(x,y) - N_min) / (N_max - N_min) × (2^D - 1)
"""

import numpy as np
import matplotlib.pyplot as plt
from typing import Tuple


class HistogramOperations:
    """Opérations sur histogrammes d'images"""
    
    @staticmethod
    def normalize_histogram(image: np.ndarray, bit_depth: int = 8) -> np.ndarray:
        """
        Normalisation d'histogramme par transformation affine
        
        Formule: f_trans(x,y) = (f(x,y) - N_min) / (N_max - N_min) × (2^D - 1)
        
        Args:
            image: Image d'entrée
            bit_depth: Profondeur de bits (D), par défaut 8 bits (0-255)
            
        Returns:
            Image normalisée
        """
        N_min = np.min(image)
        N_max = np.max(image)
        
        # Éviter division par zéro
        if N_max == N_min:
            return np.zeros_like(image)
        
        # Transformation affine
        max_value = 2**bit_depth - 1
        normalized = ((image - N_min) / (N_max - N_min)) * max_value
        
        return normalized.astype(np.uint8 if bit_depth == 8 else np.uint16)
    
    @staticmethod
    def equalize_histogram(image: np.ndarray, bit_depth: int = 8) -> np.ndarray:
        """
        Égalisation d'histogramme
        
        Algorithme:
        1. Calcul histogramme
        2. Calcul histogramme cumulé
        3. Redistribution des niveaux de gris
        
        Args:
            image: Image d'entrée
            bit_depth: Profondeur de bits
            
        Returns:
            Image égalisée
        """
        # Normaliser d'abord l'image
        image_norm = HistogramOperations.normalize_histogram(image, bit_depth)
        
        # 1. Calcul histogramme
        max_value = 2**bit_depth - 1
        hist, bins = np.histogram(image_norm.flatten(), bins=max_value+1, range=(0, max_value))
        
        # 2. Histogramme cumulé
        cdf = hist.cumsum()
        
        # Normalisation du CDF
        cdf_normalized = cdf * max_value / cdf[-1]
        
        # 3. Redistribution (mapping)
        # Utiliser le CDF comme table de correspondance
        image_equalized = np.interp(image_norm.flatten(), bins[:-1], cdf_normalized)
        
        return image_equalized.reshape(image_norm.shape).astype(np.uint8 if bit_depth == 8 else np.uint16)
    
    @staticmethod
    def compute_histogram(image: np.ndarray, bins: int = 256) -> Tuple[np.ndarray, np.ndarray]:
        """
        Calcule l'histogramme d'une image
        
        Returns:
            hist: Valeurs de l'histogramme
            bin_edges: Bords des bins
        """
        hist, bin_edges = np.histogram(image.flatten(), bins=bins, range=(0, bins-1))
        return hist, bin_edges
    
    @staticmethod
    def compare_histograms(original: np.ndarray, normalized: np.ndarray, 
                          equalized: np.ndarray, save_path: str = None):
        """
        Compare visuellement les trois versions d'une image
        
        Args:
            original: Image originale
            normalized: Image normalisée
            equalized: Image égalisée
            save_path: Chemin pour sauvegarder la figure
        """
        fig, axes = plt.subplots(2, 3, figsize=(15, 10))
        
        # Images
        axes[0, 0].imshow(original, cmap='gray')
        axes[0, 0].set_title('Image Originale')
        axes[0, 0].axis('off')
        
        axes[0, 1].imshow(normalized, cmap='gray')
        axes[0, 1].set_title('Image Normalisée')
        axes[0, 1].axis('off')
        
        axes[0, 2].imshow(equalized, cmap='gray')
        axes[0, 2].set_title('Image Égalisée')
        axes[0, 2].axis('off')
        
        # Histogrammes
        axes[1, 0].hist(original.flatten(), bins=256, color='blue', alpha=0.7)
        axes[1, 0].set_title('Histogramme Original')
        axes[1, 0].set_xlabel('Niveau de gris')
        axes[1, 0].set_ylabel('Fréquence')
        
        axes[1, 1].hist(normalized.flatten(), bins=256, color='green', alpha=0.7)
        axes[1, 1].set_title('Histogramme Normalisé')
        axes[1, 1].set_xlabel('Niveau de gris')
        axes[1, 1].set_ylabel('Fréquence')
        
        axes[1, 2].hist(equalized.flatten(), bins=256, color='red', alpha=0.7)
        axes[1, 2].set_title('Histogramme Égalisé')
        axes[1, 2].set_xlabel('Niveau de gris')
        axes[1, 2].set_ylabel('Fréquence')
        
        plt.tight_layout()
        
        if save_path:
            plt.savefig(save_path, dpi=150, bbox_inches='tight')
        
        return fig
    
    @staticmethod
    def adaptive_histogram_equalization(image: np.ndarray, clip_limit: float = 2.0, 
                                       tile_size: Tuple[int, int] = (8, 8)) -> np.ndarray:
        """
        Égalisation adaptative d'histogramme (CLAHE)
        
        Args:
            image: Image d'entrée
            clip_limit: Limite de contraste
            tile_size: Taille des tuiles
            
        Returns:
            Image égalisée adaptativement
        """
        from skimage import exposure
        
        # Normaliser d'abord
        image_norm = HistogramOperations.normalize_histogram(image)
        
        # CLAHE
        image_clahe = exposure.equalize_adapthist(
            image_norm, 
            clip_limit=clip_limit,
            nbins=256
        )
        
        return (image_clahe * 255).astype(np.uint8)


# Exemple d'utilisation
if __name__ == "__main__":
    # Créer une image test
    test_image = np.random.randint(50, 200, (256, 256), dtype=np.uint8)
    
    # Normalisation
    normalized = HistogramOperations.normalize_histogram(test_image)
    
    # Égalisation
    equalized = HistogramOperations.equalize_histogram(test_image)
    
    # Comparaison
    HistogramOperations.compare_histograms(test_image, normalized, equalized)
    plt.show()
