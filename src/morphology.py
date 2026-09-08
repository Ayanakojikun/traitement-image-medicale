"""
Module 6: Morphologie Mathématique
Implémentation sur images binaires:
- Érosion
- Dilatation
- Ouverture
- Fermeture

Élément structurant 4-connexité:
  0 1 0
  1 1 1
  0 1 0
"""

import numpy as np
from typing import Tuple


class MorphologicalOperations:
    """Opérations morphologiques sur images binaires"""
    
    @staticmethod
    def get_structuring_element(connectivity: int = 4, size: int = 3) -> np.ndarray:
        """
        Crée un élément structurant
        
        Args:
            connectivity: 4 ou 8 connexité
            size: Taille de l'élément (impair)
            
        Returns:
            Élément structurant
        """
        if connectivity == 4:
            # 4-connexité (croix)
            if size == 3:
                return np.array([[0, 1, 0],
                               [1, 1, 1],
                               [0, 1, 0]], dtype=np.uint8)
            else:
                # Générer croix de taille variable
                se = np.zeros((size, size), dtype=np.uint8)
                center = size // 2
                se[center, :] = 1  # Ligne centrale
                se[:, center] = 1  # Colonne centrale
                return se
        else:
            # 8-connexité (carré)
            return np.ones((size, size), dtype=np.uint8)
    
    @staticmethod
    def erosion(image: np.ndarray, structuring_element: np.ndarray) -> np.ndarray:
        """
        Érosion morphologique
        
        Principe: Un pixel reste à 1 si tous les pixels sous l'élément
        structurant sont à 1
        
        Effet: Réduit les objets, supprime petites structures
        
        Args:
            image: Image binaire (0 ou 255)
            structuring_element: Élément structurant
            
        Returns:
            Image érodée
        """
        # Normaliser image en 0/1
        binary = (image > 0).astype(np.uint8)
        
        rows, cols = binary.shape
        se_rows, se_cols = structuring_element.shape
        pad_r = se_rows // 2
        pad_c = se_cols // 2
        
        # Padding
        padded = np.pad(binary, ((pad_r, pad_r), (pad_c, pad_c)), mode='constant', constant_values=0)
        
        # Résultat
        eroded = np.zeros_like(binary)
        
        # Érosion
        for i in range(rows):
            for j in range(cols):
                # Extraction région
                region = padded[i:i+se_rows, j:j+se_cols]
                
                # Vérifier si tous les pixels sous SE sont à 1
                if np.all(region[structuring_element == 1] == 1):
                    eroded[i, j] = 1
        
        return (eroded * 255).astype(np.uint8)
    
    @staticmethod
    def dilation(image: np.ndarray, structuring_element: np.ndarray) -> np.ndarray:
        """
        Dilatation morphologique
        
        Principe: Un pixel passe à 1 si au moins un pixel sous l'élément
        structurant est à 1
        
        Effet: Agrandit les objets, comble petits trous
        
        Args:
            image: Image binaire (0 ou 255)
            structuring_element: Élément structurant
            
        Returns:
            Image dilatée
        """
        # Normaliser image en 0/1
        binary = (image > 0).astype(np.uint8)
        
        rows, cols = binary.shape
        se_rows, se_cols = structuring_element.shape
        pad_r = se_rows // 2
        pad_c = se_cols // 2
        
        # Padding
        padded = np.pad(binary, ((pad_r, pad_r), (pad_c, pad_c)), mode='constant', constant_values=0)
        
        # Résultat
        dilated = np.zeros_like(binary)
        
        # Dilatation
        for i in range(rows):
            for j in range(cols):
                # Extraction région
                region = padded[i:i+se_rows, j:j+se_cols]
                
                # Vérifier si au moins un pixel sous SE est à 1
                if np.any(region[structuring_element == 1] == 1):
                    dilated[i, j] = 1
        
        return (dilated * 255).astype(np.uint8)
    
    @staticmethod
    def opening(image: np.ndarray, structuring_element: np.ndarray) -> np.ndarray:
        """
        Ouverture morphologique = Érosion suivie de Dilatation
        
        Effet: Supprime petites structures, lisse contours externes,
        sépare objets connectés finement
        
        Args:
            image: Image binaire
            structuring_element: Élément structurant
            
        Returns:
            Image après ouverture
        """
        eroded = MorphologicalOperations.erosion(image, structuring_element)
        opened = MorphologicalOperations.dilation(eroded, structuring_element)
        return opened
    
    @staticmethod
    def closing(image: np.ndarray, structuring_element: np.ndarray) -> np.ndarray:
        """
        Fermeture morphologique = Dilatation suivie d'Érosion
        
        Effet: Comble petits trous, lisse contours internes,
        connecte objets proches
        
        Args:
            image: Image binaire
            structuring_element: Élément structurant
            
        Returns:
            Image après fermeture
        """
        dilated = MorphologicalOperations.dilation(image, structuring_element)
        closed = MorphologicalOperations.erosion(dilated, structuring_element)
        return closed
    
    @staticmethod
    def morphological_gradient(image: np.ndarray, 
                              structuring_element: np.ndarray) -> np.ndarray:
        """
        Gradient morphologique = Dilatation - Érosion
        
        Effet: Détection de contours
        """
        dilated = MorphologicalOperations.dilation(image, structuring_element)
        eroded = MorphologicalOperations.erosion(image, structuring_element)
        
        gradient = dilated.astype(np.int16) - eroded.astype(np.int16)
        gradient = np.clip(gradient, 0, 255).astype(np.uint8)
        
        return gradient
    
    @staticmethod
    def top_hat(image: np.ndarray, structuring_element: np.ndarray) -> np.ndarray:
        """
        Top-hat = Image - Ouverture
        
        Effet: Extrait structures plus petites que l'élément structurant
        """
        opened = MorphologicalOperations.opening(image, structuring_element)
        top_hat = image.astype(np.int16) - opened.astype(np.int16)
        top_hat = np.clip(top_hat, 0, 255).astype(np.uint8)
        
        return top_hat
    
    @staticmethod
    def black_hat(image: np.ndarray, structuring_element: np.ndarray) -> np.ndarray:
        """
        Black-hat = Fermeture - Image
        
        Effet: Extrait structures sombres plus petites que l'élément structurant
        """
        closed = MorphologicalOperations.closing(image, structuring_element)
        black_hat = closed.astype(np.int16) - image.astype(np.int16)
        black_hat = np.clip(black_hat, 0, 255).astype(np.uint8)
        
        return black_hat
    
    @staticmethod
    def compare_operations(image: np.ndarray, connectivity: int = 4):
        """
        Compare visuellement les opérations morphologiques
        
        Args:
            image: Image binaire
            connectivity: 4 ou 8 connexité
        """
        import matplotlib.pyplot as plt
        
        se = MorphologicalOperations.get_structuring_element(connectivity)
        
        eroded = MorphologicalOperations.erosion(image, se)
        dilated = MorphologicalOperations.dilation(image, se)
        opened = MorphologicalOperations.opening(image, se)
        closed = MorphologicalOperations.closing(image, se)
        gradient = MorphologicalOperations.morphological_gradient(image, se)
        
        fig, axes = plt.subplots(2, 3, figsize=(15, 10))
        
        axes[0, 0].imshow(image, cmap='gray')
        axes[0, 0].set_title('Image Originale')
        axes[0, 0].axis('off')
        
        axes[0, 1].imshow(eroded, cmap='gray')
        axes[0, 1].set_title('Érosion')
        axes[0, 1].axis('off')
        
        axes[0, 2].imshow(dilated, cmap='gray')
        axes[0, 2].set_title('Dilatation')
        axes[0, 2].axis('off')
        
        axes[1, 0].imshow(opened, cmap='gray')
        axes[1, 0].set_title('Ouverture')
        axes[1, 0].axis('off')
        
        axes[1, 1].imshow(closed, cmap='gray')
        axes[1, 1].set_title('Fermeture')
        axes[1, 1].axis('off')
        
        axes[1, 2].imshow(gradient, cmap='gray')
        axes[1, 2].set_title('Gradient Morphologique')
        axes[1, 2].axis('off')
        
        plt.tight_layout()
        return fig


# Exemple d'utilisation
if __name__ == "__main__":
    import matplotlib.pyplot as plt
    
    # Créer image binaire test
    test_image = np.zeros((200, 200), dtype=np.uint8)
    test_image[50:150, 50:150] = 255
    test_image[80:120, 80:120] = 0  # Trou
    
    # Élément structurant 4-connexité
    se = MorphologicalOperations.get_structuring_element(4)
    
    # Comparaison
    MorphologicalOperations.compare_operations(test_image, 4)
    plt.show()
