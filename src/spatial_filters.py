"""
Module 4: Filtrage Spatial (Convolution 2D)
Implémentation:
- Filtres linéaires: moyenneur, gaussien, binomial, Sobel, Laplacien
- Filtres non-linéaires: médian, L-filtre
- Convolution 2D manuelle
"""

import numpy as np
from scipy import signal
from typing import Tuple


class SpatialFilters:
    """Filtres spatiaux pour traitement d'images"""
    
    @staticmethod
    def convolve2d_manual(image: np.ndarray, kernel: np.ndarray, 
                         padding: str = 'same') -> np.ndarray:
        """
        Convolution 2D manuelle (implémentation pédagogique)
        
        Args:
            image: Image d'entrée
            kernel: Noyau de convolution
            padding: Type de padding ('same', 'valid')
            
        Returns:
            Image convoluée
        """
        if padding == 'same':
            # Padding pour conserver la taille
            pad_h = kernel.shape[0] // 2
            pad_w = kernel.shape[1] // 2
            image_padded = np.pad(image, ((pad_h, pad_h), (pad_w, pad_w)), mode='edge')
        else:
            image_padded = image
        
        # Dimensions
        img_h, img_w = image_padded.shape
        ker_h, ker_w = kernel.shape
        out_h = img_h - ker_h + 1
        out_w = img_w - ker_w + 1
        
        # Convolution manuelle
        output = np.zeros((out_h, out_w))
        
        for i in range(out_h):
            for j in range(out_w):
                # Extraction région
                region = image_padded[i:i+ker_h, j:j+ker_w]
                # Produit élément par élément et somme
                output[i, j] = np.sum(region * kernel)
        
        return output
    
    # ========== FILTRES LINÉAIRES ==========
    
    @staticmethod
    def mean_filter(size: int = 3) -> np.ndarray:
        """
        Filtre moyenneur
        Tous les coefficients égaux, somme = 1
        """
        kernel = np.ones((size, size)) / (size * size)
        return kernel
    
    @staticmethod
    def gaussian_filter(size: int = 5, sigma: float = 1.0) -> np.ndarray:
        """
        Filtre gaussien
        G(x,y) = (1/(2πσ²)) * exp(-(x²+y²)/(2σ²))
        """
        ax = np.arange(-size // 2 + 1., size // 2 + 1.)
        xx, yy = np.meshgrid(ax, ax)
        
        kernel = np.exp(-(xx**2 + yy**2) / (2. * sigma**2))
        
        # Normalisation (somme = 1)
        kernel = kernel / np.sum(kernel)
        
        return kernel
    
    @staticmethod
    def binomial_filter(size: int = 5) -> np.ndarray:
        """
        Filtre binomial (approximation gaussienne)
        Construit par produit de vecteurs binomiaux
        """
        # Vecteur binomial 1D
        if size == 3:
            vec = np.array([1, 2, 1])
        elif size == 5:
            vec = np.array([1, 4, 6, 4, 1])
        elif size == 7:
            vec = np.array([1, 6, 15, 20, 15, 6, 1])
        else:
            # Générer avec coefficients binomiaux
            from scipy.special import comb
            vec = np.array([comb(size-1, i) for i in range(size)])
        
        # Produit externe pour obtenir 2D
        kernel = np.outer(vec, vec)
        
        # Normalisation
        kernel = kernel / np.sum(kernel)
        
        return kernel
    
    @staticmethod
    def sobel_x() -> np.ndarray:
        """
        Filtre Sobel X (détection contours verticaux)
        """
        return np.array([[-1, 0, 1],
                        [-2, 0, 2],
                        [-1, 0, 1]])
    
    @staticmethod
    def sobel_y() -> np.ndarray:
        """
        Filtre Sobel Y (détection contours horizontaux)
        """
        return np.array([[-1, -2, -1],
                        [ 0,  0,  0],
                        [ 1,  2,  1]])
    
    @staticmethod
    def laplacian_4() -> np.ndarray:
        """
        Laplacien 4-connexité
        Détection de contours omnidirectionnels
        """
        return np.array([[ 0, -1,  0],
                        [-1,  4, -1],
                        [ 0, -1,  0]])
    
    @staticmethod
    def laplacian_8() -> np.ndarray:
        """
        Laplacien 8-connexité
        """
        return np.array([[-1, -1, -1],
                        [-1,  8, -1],
                        [-1, -1, -1]])
    
    @staticmethod
    def apply_filter(image: np.ndarray, kernel: np.ndarray, 
                    manual: bool = False) -> np.ndarray:
        """
        Applique un filtre à une image
        
        Args:
            image: Image d'entrée
            kernel: Noyau de convolution
            manual: Utiliser convolution manuelle (plus lent)
            
        Returns:
            Image filtrée
        """
        if manual:
            return SpatialFilters.convolve2d_manual(image, kernel)
        else:
            return signal.convolve2d(image, kernel, mode='same', boundary='symm')
    
    # ========== FILTRES NON-LINÉAIRES ==========
    
    @staticmethod
    def median_filter(image: np.ndarray, size: int = 3) -> np.ndarray:
        """
        Filtre médian (efficace contre bruit impulsionnel)
        
        Args:
            image: Image d'entrée
            size: Taille de la fenêtre
            
        Returns:
            Image filtrée
        """
        from scipy.ndimage import median_filter
        return median_filter(image, size=size)
    
    @staticmethod
    def l_filter(image: np.ndarray, size: int = 3, l: int = 1) -> np.ndarray:
        """
        L-filtre (moyenne des L valeurs extrêmes supprimées)
        
        Args:
            image: Image d'entrée
            size: Taille de la fenêtre
            l: Nombre de valeurs extrêmes à supprimer de chaque côté
            
        Returns:
            Image filtrée
        """
        pad = size // 2
        image_padded = np.pad(image, pad, mode='edge')
        output = np.zeros_like(image)
        
        for i in range(image.shape[0]):
            for j in range(image.shape[1]):
                # Extraction fenêtre
                window = image_padded[i:i+size, j:j+size].flatten()
                # Tri
                window_sorted = np.sort(window)
                # Suppression des L valeurs extrêmes
                window_trimmed = window_sorted[l:-l] if l > 0 else window_sorted
                # Moyenne
                output[i, j] = np.mean(window_trimmed)
        
        return output
    
    @staticmethod
    def add_gaussian_noise(image: np.ndarray, mean: float = 0, 
                          std: float = 25) -> np.ndarray:
        """Ajoute du bruit gaussien"""
        noise = np.random.normal(mean, std, image.shape)
        noisy = image + noise
        return np.clip(noisy, 0, 255).astype(np.uint8)
    
    @staticmethod
    def add_salt_pepper_noise(image: np.ndarray, amount: float = 0.05) -> np.ndarray:
        """Ajoute du bruit poivre et sel"""
        noisy = image.copy()
        
        # Sel (blanc)
        num_salt = int(amount * image.size * 0.5)
        coords = [np.random.randint(0, i, num_salt) for i in image.shape]
        noisy[coords[0], coords[1]] = 255
        
        # Poivre (noir)
        num_pepper = int(amount * image.size * 0.5)
        coords = [np.random.randint(0, i, num_pepper) for i in image.shape]
        noisy[coords[0], coords[1]] = 0
        
        return noisy


# Exemple d'utilisation
if __name__ == "__main__":
    import matplotlib.pyplot as plt
    
    # Image test
    test_image = np.random.randint(0, 255, (256, 256), dtype=np.uint8)
    
    # Test filtres
    mean_filtered = SpatialFilters.apply_filter(test_image, SpatialFilters.mean_filter(5))
    gaussian_filtered = SpatialFilters.apply_filter(test_image, SpatialFilters.gaussian_filter(5, 1.5))
    
    # Affichage
    fig, axes = plt.subplots(1, 3, figsize=(15, 5))
    axes[0].imshow(test_image, cmap='gray')
    axes[0].set_title('Original')
    axes[1].imshow(mean_filtered, cmap='gray')
    axes[1].set_title('Filtre Moyenneur')
    axes[2].imshow(gaussian_filtered, cmap='gray')
    axes[2].set_title('Filtre Gaussien')
    plt.show()
