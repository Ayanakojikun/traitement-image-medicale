"""
Module 7: Segmentation
Implémentation:
- Seuillage global (Otsu)
- Seuillage adaptatif
- Segmentation basée histogramme
- Regroupement par classes (K-means)
"""

import numpy as np
from typing import Tuple, List
from scipy import ndimage


class Segmentation:
    """Méthodes de segmentation d'images"""
    
    # ========== SEUILLAGE GLOBAL ==========
    
    @staticmethod
    def otsu_threshold(image: np.ndarray) -> Tuple[int, np.ndarray]:
        """
        Seuillage automatique d'Otsu
        
        Principe: Maximise la variance inter-classes
        σ²_between = w0 * w1 * (μ0 - μ1)²
        
        Args:
            image: Image en niveaux de gris
            
        Returns:
            threshold: Seuil optimal
            binary: Image binaire
        """
        # Normaliser en 0-255
        image_norm = ((image - image.min()) / (image.max() - image.min()) * 255).astype(np.uint8)
        
        # Histogramme
        hist, bins = np.histogram(image_norm.flatten(), bins=256, range=(0, 256))
        hist = hist.astype(float)
        
        # Probabilités
        prob = hist / hist.sum()
        
        # Variance inter-classes pour chaque seuil
        max_variance = 0
        optimal_threshold = 0
        
        for t in range(1, 256):
            # Classe 0: [0, t-1]
            w0 = prob[:t].sum()
            # Classe 1: [t, 255]
            w1 = prob[t:].sum()
            
            if w0 == 0 or w1 == 0:
                continue
            
            # Moyennes
            mu0 = (prob[:t] * np.arange(t)).sum() / w0
            mu1 = (prob[t:] * np.arange(t, 256)).sum() / w1
            
            # Variance inter-classes
            variance = w0 * w1 * (mu0 - mu1) ** 2
            
            if variance > max_variance:
                max_variance = variance
                optimal_threshold = t
        
        # Application seuil
        binary = (image_norm >= optimal_threshold).astype(np.uint8) * 255
        
        return optimal_threshold, binary
    
    @staticmethod
    def global_threshold(image: np.ndarray, threshold: int = 128) -> np.ndarray:
        """
        Seuillage global simple
        
        Args:
            image: Image en niveaux de gris
            threshold: Valeur de seuil
            
        Returns:
            Image binaire
        """
        return (image >= threshold).astype(np.uint8) * 255
    
    # ========== SEUILLAGE ADAPTATIF ==========
    
    @staticmethod
    def adaptive_threshold(image: np.ndarray, block_size: int = 11, 
                          c: int = 2, method: str = 'mean') -> np.ndarray:
        """
        Seuillage adaptatif
        
        Le seuil est calculé localement pour chaque pixel
        T(x,y) = moyenne_locale(x,y) - C
        
        Args:
            image: Image en niveaux de gris
            block_size: Taille du voisinage (impair)
            c: Constante soustraite à la moyenne
            method: 'mean' ou 'gaussian'
            
        Returns:
            Image binaire
        """
        from scipy.ndimage import uniform_filter, gaussian_filter
        
        # Normaliser
        image_norm = ((image - image.min()) / (image.max() - image.min()) * 255).astype(np.uint8)
        
        # Calcul seuil local
        if method == 'mean':
            local_mean = uniform_filter(image_norm.astype(float), size=block_size)
        else:  # gaussian
            local_mean = gaussian_filter(image_norm.astype(float), sigma=block_size/6)
        
        # Seuillage adaptatif
        binary = (image_norm > (local_mean - c)).astype(np.uint8) * 255
        
        return binary
    
    # ========== SEGMENTATION PAR HISTOGRAMME ==========
    
    @staticmethod
    def multi_threshold(image: np.ndarray, num_classes: int = 3) -> Tuple[List[int], np.ndarray]:
        """
        Seuillage multiple basé sur l'histogramme
        
        Divise l'image en plusieurs classes
        
        Args:
            image: Image en niveaux de gris
            num_classes: Nombre de classes
            
        Returns:
            thresholds: Liste des seuils
            segmented: Image segmentée
        """
        # Normaliser
        image_norm = ((image - image.min()) / (image.max() - image.min()) * 255).astype(np.uint8)
        
        # Histogramme
        hist, bins = np.histogram(image_norm.flatten(), bins=256, range=(0, 256))
        
        # Trouver pics dans l'histogramme
        from scipy.signal import find_peaks
        peaks, _ = find_peaks(hist, distance=20)
        
        # Si pas assez de pics, diviser uniformément
        if len(peaks) < num_classes:
            thresholds = [int(256 * i / num_classes) for i in range(1, num_classes)]
        else:
            # Sélectionner les pics les plus importants
            peak_values = hist[peaks]
            top_peaks = peaks[np.argsort(peak_values)[-num_classes:]]
            thresholds = sorted(top_peaks)
        
        # Segmentation
        segmented = np.zeros_like(image_norm)
        
        for i, threshold in enumerate(thresholds):
            if i == 0:
                segmented[image_norm < threshold] = int(255 * i / num_classes)
            else:
                segmented[(image_norm >= thresholds[i-1]) & (image_norm < threshold)] = int(255 * i / num_classes)
        
        segmented[image_norm >= thresholds[-1]] = 255
        
        return thresholds, segmented
    
    # ========== REGROUPEMENT PAR CLASSES (K-MEANS) ==========
    
    @staticmethod
    def kmeans_segmentation(image: np.ndarray, k: int = 3, 
                           max_iter: int = 100) -> Tuple[np.ndarray, np.ndarray]:
        """
        Segmentation par K-means
        
        Regroupe les pixels en K classes selon leur intensité
        
        Args:
            image: Image en niveaux de gris
            k: Nombre de classes
            max_iter: Nombre maximum d'itérations
            
        Returns:
            labels: Image des labels (0 à k-1)
            segmented: Image segmentée
        """
        # Normaliser
        image_norm = ((image - image.min()) / (image.max() - image.min()) * 255).astype(np.uint8)
        
        # Reshape pour K-means
        pixels = image_norm.flatten().reshape(-1, 1).astype(float)
        
        # Initialisation centres (uniformément répartis)
        centers = np.linspace(0, 255, k).reshape(-1, 1)
        
        # K-means
        for iteration in range(max_iter):
            # Assignment: assigner chaque pixel au centre le plus proche
            distances = np.abs(pixels - centers.T)
            labels = np.argmin(distances, axis=1)
            
            # Update: recalculer centres
            new_centers = np.array([pixels[labels == i].mean() if np.any(labels == i) else centers[i] 
                                   for i in range(k)]).reshape(-1, 1)
            
            # Convergence
            if np.allclose(centers, new_centers):
                break
            
            centers = new_centers
        
        # Créer image segmentée
        segmented = np.zeros_like(pixels)
        for i in range(k):
            segmented[labels == i] = centers[i]
        
        labels = labels.reshape(image_norm.shape)
        segmented = segmented.reshape(image_norm.shape).astype(np.uint8)
        
        return labels, segmented
    
    # ========== SEGMENTATION PAR RÉGION ==========
    
    @staticmethod
    def region_growing(image: np.ndarray, seed: Tuple[int, int], 
                      threshold: int = 10) -> np.ndarray:
        """
        Segmentation par croissance de région
        
        Args:
            image: Image en niveaux de gris
            seed: Point de départ (y, x)
            threshold: Seuil de similarité
            
        Returns:
            Masque de la région
        """
        rows, cols = image.shape
        segmented = np.zeros_like(image, dtype=np.uint8)
        
        # File de pixels à traiter
        to_process = [seed]
        processed = set()
        
        seed_value = image[seed]
        
        while to_process:
            y, x = to_process.pop(0)
            
            if (y, x) in processed:
                continue
            
            if y < 0 or y >= rows or x < 0 or x >= cols:
                continue
            
            # Vérifier similarité
            if abs(int(image[y, x]) - int(seed_value)) <= threshold:
                segmented[y, x] = 255
                processed.add((y, x))
                
                # Ajouter voisins 4-connexité
                to_process.extend([(y-1, x), (y+1, x), (y, x-1), (y, x+1)])
        
        return segmented
    
    @staticmethod
    def overlay_contours(image: np.ndarray, segmented: np.ndarray) -> np.ndarray:
        """
        Superpose les contours de la segmentation sur l'image originale
        
        Args:
            image: Image originale
            segmented: Image segmentée
            
        Returns:
            Image avec contours superposés
        """
        from scipy import ndimage
        
        # Détection contours
        contours = ndimage.binary_dilation(segmented) ^ segmented
        
        # Conversion RGB si nécessaire
        if len(image.shape) == 2:
            overlay = np.stack([image, image, image], axis=-1)
        else:
            overlay = image.copy()
        
        # Superposition en rouge
        overlay[contours > 0] = [255, 0, 0]
        
        return overlay


# Exemple d'utilisation
if __name__ == "__main__":
    import matplotlib.pyplot as plt
    
    # Image test
    test_image = np.random.randint(0, 255, (256, 256), dtype=np.uint8)
    
    # Seuillage Otsu
    threshold, binary = Segmentation.otsu_threshold(test_image)
    print(f"Seuil Otsu: {threshold}")
    
    # K-means
    labels, segmented = Segmentation.kmeans_segmentation(test_image, k=4)
    
    # Affichage
    fig, axes = plt.subplots(1, 3, figsize=(15, 5))
    axes[0].imshow(test_image, cmap='gray')
    axes[0].set_title('Original')
    axes[1].imshow(binary, cmap='gray')
    axes[1].set_title(f'Otsu (seuil={threshold})')
    axes[2].imshow(segmented, cmap='gray')
    axes[2].set_title('K-means (k=4)')
    plt.show()
