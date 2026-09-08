"""
Module 5: Détection de contours
Implémentation:
- Approche gradient (Canny): norme gradient, suppression non-maxima, double seuillage
- Approche Laplacien: passages par zéro
"""

import numpy as np
from scipy import ndimage
from src.spatial_filters import SpatialFilters


class EdgeDetection:
    """Détection de contours par différentes approches"""
    
    # ========== APPROCHE GRADIENT ==========
    
    @staticmethod
    def compute_gradient(image: np.ndarray) -> Tuple[np.ndarray, np.ndarray, np.ndarray]:
        """
        Calcule le gradient avec Sobel
        
        Returns:
            magnitude: Norme du gradient
            direction: Direction du gradient (en radians)
            gx, gy: Gradients X et Y
        """
        # Filtres Sobel
        sobel_x = SpatialFilters.sobel_x()
        sobel_y = SpatialFilters.sobel_y()
        
        # Calcul gradients
        gx = SpatialFilters.apply_filter(image.astype(float), sobel_x)
        gy = SpatialFilters.apply_filter(image.astype(float), sobel_y)
        
        # Norme du gradient: |∇f| = √(gx² + gy²)
        magnitude = np.sqrt(gx**2 + gy**2)
        
        # Direction: θ = arctan(gy/gx)
        direction = np.arctan2(gy, gx)
        
        return magnitude, direction, gx, gy
    
    @staticmethod
    def non_maximum_suppression(magnitude: np.ndarray, 
                               direction: np.ndarray) -> np.ndarray:
        """
        Suppression des non-maxima
        Affine les contours en ne gardant que les maxima locaux
        dans la direction du gradient
        """
        rows, cols = magnitude.shape
        suppressed = np.zeros_like(magnitude)
        
        # Conversion direction en degrés
        angle = direction * 180. / np.pi
        angle[angle < 0] += 180
        
        for i in range(1, rows-1):
            for j in range(1, cols-1):
                q = 255
                r = 255
                
                # Angle 0° (horizontal)
                if (0 <= angle[i,j] < 22.5) or (157.5 <= angle[i,j] <= 180):
                    q = magnitude[i, j+1]
                    r = magnitude[i, j-1]
                # Angle 45°
                elif 22.5 <= angle[i,j] < 67.5:
                    q = magnitude[i+1, j-1]
                    r = magnitude[i-1, j+1]
                # Angle 90° (vertical)
                elif 67.5 <= angle[i,j] < 112.5:
                    q = magnitude[i+1, j]
                    r = magnitude[i-1, j]
                # Angle 135°
                elif 112.5 <= angle[i,j] < 157.5:
                    q = magnitude[i-1, j-1]
                    r = magnitude[i+1, j+1]
                
                # Garder seulement si maximum local
                if magnitude[i,j] >= q and magnitude[i,j] >= r:
                    suppressed[i,j] = magnitude[i,j]
        
        return suppressed
    
    @staticmethod
    def double_threshold(image: np.ndarray, low_ratio: float = 0.05, 
                        high_ratio: float = 0.15) -> Tuple[np.ndarray, np.ndarray, np.ndarray]:
        """
        Double seuillage (hystérésis)
        
        Args:
            image: Image après suppression non-maxima
            low_ratio: Ratio pour seuil bas
            high_ratio: Ratio pour seuil haut
            
        Returns:
            strong: Pixels forts (contours certains)
            weak: Pixels faibles (contours potentiels)
            result: Image finale
        """
        high_threshold = image.max() * high_ratio
        low_threshold = high_threshold * low_ratio
        
        strong = 255
        weak = 75
        
        result = np.zeros_like(image)
        
        # Classification pixels
        strong_i, strong_j = np.where(image >= high_threshold)
        weak_i, weak_j = np.where((image >= low_threshold) & (image < high_threshold))
        
        result[strong_i, strong_j] = strong
        result[weak_i, weak_j] = weak
        
        return result, strong, weak
    
    @staticmethod
    def hysteresis(image: np.ndarray, strong: int = 255, weak: int = 75) -> np.ndarray:
        """
        Hystérésis: connecte les pixels faibles aux pixels forts
        """
        rows, cols = image.shape
        
        for i in range(1, rows-1):
            for j in range(1, cols-1):
                if image[i, j] == weak:
                    # Vérifier voisinage 8-connexité
                    if ((image[i+1, j-1] == strong) or (image[i+1, j] == strong) or 
                        (image[i+1, j+1] == strong) or (image[i, j-1] == strong) or 
                        (image[i, j+1] == strong) or (image[i-1, j-1] == strong) or 
                        (image[i-1, j] == strong) or (image[i-1, j+1] == strong)):
                        image[i, j] = strong
                    else:
                        image[i, j] = 0
        
        return image
    
    @staticmethod
    def canny_edge_detection(image: np.ndarray, low_ratio: float = 0.05,
                            high_ratio: float = 0.15, 
                            sigma: float = 1.4) -> np.ndarray:
        """
        Détection de contours Canny complète
        
        Étapes:
        1. Lissage gaussien
        2. Calcul gradient
        3. Suppression non-maxima
        4. Double seuillage
        5. Hystérésis
        
        Args:
            image: Image d'entrée
            low_ratio: Ratio seuil bas
            high_ratio: Ratio seuil haut
            sigma: Écart-type du filtre gaussien
            
        Returns:
            Contours détectés
        """
        # 1. Lissage gaussien
        gaussian = SpatialFilters.gaussian_filter(5, sigma)
        smoothed = SpatialFilters.apply_filter(image, gaussian)
        
        # 2. Calcul gradient
        magnitude, direction, _, _ = EdgeDetection.compute_gradient(smoothed)
        
        # 3. Suppression non-maxima
        suppressed = EdgeDetection.non_maximum_suppression(magnitude, direction)
        
        # 4. Double seuillage
        thresholded, strong, weak = EdgeDetection.double_threshold(
            suppressed, low_ratio, high_ratio
        )
        
        # 5. Hystérésis
        edges = EdgeDetection.hysteresis(thresholded, strong, weak)
        
        return edges
    
    # ========== APPROCHE LAPLACIEN ==========
    
    @staticmethod
    def laplacian_edge_detection(image: np.ndarray, 
                                 connectivity: int = 4,
                                 threshold: float = 0.1) -> np.ndarray:
        """
        Détection de contours par Laplacien
        Détecte les passages par zéro
        
        Args:
            image: Image d'entrée
            connectivity: 4 ou 8 connexité
            threshold: Seuil pour passages par zéro
            
        Returns:
            Contours détectés
        """
        # Lissage préalable
        gaussian = SpatialFilters.gaussian_filter(5, 1.4)
        smoothed = SpatialFilters.apply_filter(image, gaussian)
        
        # Application Laplacien
        if connectivity == 4:
            laplacian = SpatialFilters.laplacian_4()
        else:
            laplacian = SpatialFilters.laplacian_8()
        
        laplacian_image = SpatialFilters.apply_filter(smoothed, laplacian)
        
        # Détection passages par zéro
        edges = EdgeDetection.zero_crossing(laplacian_image, threshold)
        
        return edges
    
    @staticmethod
    def zero_crossing(laplacian: np.ndarray, threshold: float = 0.1) -> np.ndarray:
        """
        Détecte les passages par zéro dans l'image Laplacienne
        
        Un passage par zéro indique un changement de signe,
        donc un contour potentiel
        """
        rows, cols = laplacian.shape
        edges = np.zeros_like(laplacian, dtype=np.uint8)
        
        # Normalisation pour seuillage
        threshold_value = np.abs(laplacian).max() * threshold
        
        for i in range(1, rows-1):
            for j in range(1, cols-1):
                # Vérifier passages par zéro dans voisinage
                neighbors = [
                    laplacian[i-1, j], laplacian[i+1, j],
                    laplacian[i, j-1], laplacian[i, j+1]
                ]
                
                # Si changement de signe et gradient suffisant
                if laplacian[i, j] * min(neighbors) < 0:
                    if np.abs(laplacian[i, j] - min(neighbors)) > threshold_value:
                        edges[i, j] = 255
        
        return edges


# Exemple d'utilisation
if __name__ == "__main__":
    import matplotlib.pyplot as plt
    
    # Image test
    test_image = np.random.randint(0, 255, (256, 256), dtype=np.uint8)
    
    # Détection Canny
    edges_canny = EdgeDetection.canny_edge_detection(test_image)
    
    # Détection Laplacien
    edges_laplacian = EdgeDetection.laplacian_edge_detection(test_image)
    
    # Affichage
    fig, axes = plt.subplots(1, 3, figsize=(15, 5))
    axes[0].imshow(test_image, cmap='gray')
    axes[0].set_title('Original')
    axes[1].imshow(edges_canny, cmap='gray')
    axes[1].set_title('Contours Canny')
    axes[2].imshow(edges_laplacian, cmap='gray')
    axes[2].set_title('Contours Laplacien')
    plt.show()
