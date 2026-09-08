"""
Module 9 (Bonus): Compression d'images
Implémentation:
- DCT (Discrete Cosine Transform) sur blocs 8×8
- Quantification
- Calcul PSNR (Peak Signal-to-Noise Ratio)
"""

import numpy as np
from scipy.fftpack import dct, idct
from typing import Tuple


class ImageCompression:
    """Compression d'images par DCT"""
    
    # Matrice de quantification JPEG standard
    QUANTIZATION_MATRIX = np.array([
        [16, 11, 10, 16, 24, 40, 51, 61],
        [12, 12, 14, 19, 26, 58, 60, 55],
        [14, 13, 16, 24, 40, 57, 69, 56],
        [14, 17, 22, 29, 51, 87, 80, 62],
        [18, 22, 37, 56, 68, 109, 103, 77],
        [24, 35, 55, 64, 81, 104, 113, 92],
        [49, 64, 78, 87, 103, 121, 120, 101],
        [72, 92, 95, 98, 112, 100, 103, 99]
    ])
    
    @staticmethod
    def dct2d(block: np.ndarray) -> np.ndarray:
        """
        DCT 2D sur un bloc
        
        DCT(u,v) = α(u)α(v) Σ Σ f(x,y) cos[(2x+1)uπ/16] cos[(2y+1)vπ/16]
        
        Args:
            block: Bloc 8×8
            
        Returns:
            Coefficients DCT
        """
        return dct(dct(block.T, norm='ortho').T, norm='ortho')
    
    @staticmethod
    def idct2d(block: np.ndarray) -> np.ndarray:
        """
        DCT inverse 2D
        
        Args:
            block: Coefficients DCT
            
        Returns:
            Bloc spatial reconstruit
        """
        return idct(idct(block.T, norm='ortho').T, norm='ortho')
    
    @staticmethod
    def quantize(dct_block: np.ndarray, quality: int = 50) -> np.ndarray:
        """
        Quantification des coefficients DCT
        
        Q(u,v) = round(DCT(u,v) / (QM(u,v) * scale))
        
        Args:
            dct_block: Coefficients DCT
            quality: Qualité (1-100, 100 = meilleure qualité)
            
        Returns:
            Coefficients quantifiés
        """
        # Calcul facteur d'échelle selon qualité
        if quality < 50:
            scale = 5000 / quality
        else:
            scale = 200 - 2 * quality
        
        # Matrice de quantification ajustée
        quant_matrix = np.floor((ImageCompression.QUANTIZATION_MATRIX * scale + 50) / 100)
        quant_matrix[quant_matrix == 0] = 1
        
        # Quantification
        quantized = np.round(dct_block / quant_matrix)
        
        return quantized
    
    @staticmethod
    def dequantize(quantized_block: np.ndarray, quality: int = 50) -> np.ndarray:
        """
        Déquantification
        
        Args:
            quantized_block: Coefficients quantifiés
            quality: Qualité utilisée pour quantification
            
        Returns:
            Coefficients DCT approximés
        """
        # Calcul facteur d'échelle
        if quality < 50:
            scale = 5000 / quality
        else:
            scale = 200 - 2 * quality
        
        # Matrice de quantification
        quant_matrix = np.floor((ImageCompression.QUANTIZATION_MATRIX * scale + 50) / 100)
        quant_matrix[quant_matrix == 0] = 1
        
        # Déquantification
        dequantized = quantized_block * quant_matrix
        
        return dequantized
    
    @staticmethod
    def compress_image(image: np.ndarray, quality: int = 50) -> Tuple[list, Tuple[int, int]]:
        """
        Compresse une image complète
        
        Args:
            image: Image en niveaux de gris
            quality: Qualité de compression (1-100)
            
        Returns:
            compressed_blocks: Liste de blocs DCT quantifiés
            original_shape: Dimensions originales
        """
        # Padding si nécessaire pour avoir dimensions multiples de 8
        h, w = image.shape
        pad_h = (8 - h % 8) % 8
        pad_w = (8 - w % 8) % 8
        
        padded = np.pad(image, ((0, pad_h), (0, pad_w)), mode='edge')
        
        # Traitement par blocs 8×8
        compressed_blocks = []
        
        for i in range(0, padded.shape[0], 8):
            for j in range(0, padded.shape[1], 8):
                # Extraction bloc
                block = padded[i:i+8, j:j+8].astype(float)
                
                # Centrage autour de 0
                block -= 128
                
                # DCT
                dct_block = ImageCompression.dct2d(block)
                
                # Quantification
                quantized = ImageCompression.quantize(dct_block, quality)
                
                compressed_blocks.append(quantized)
        
        return compressed_blocks, (h, w)
    
    @staticmethod
    def decompress_image(compressed_blocks: list, original_shape: Tuple[int, int],
                        quality: int = 50) -> np.ndarray:
        """
        Décompresse une image
        
        Args:
            compressed_blocks: Blocs DCT quantifiés
            original_shape: Dimensions originales
            quality: Qualité utilisée pour compression
            
        Returns:
            Image décompressée
        """
        h, w = original_shape
        pad_h = (8 - h % 8) % 8
        pad_w = (8 - w % 8) % 8
        
        padded_h = h + pad_h
        padded_w = w + pad_w
        
        # Reconstruction
        reconstructed = np.zeros((padded_h, padded_w))
        
        block_idx = 0
        for i in range(0, padded_h, 8):
            for j in range(0, padded_w, 8):
                # Déquantification
                dequantized = ImageCompression.dequantize(
                    compressed_blocks[block_idx], quality
                )
                
                # IDCT
                block = ImageCompression.idct2d(dequantized)
                
                # Recentrage
                block += 128
                
                # Placement dans image
                reconstructed[i:i+8, j:j+8] = block
                
                block_idx += 1
        
        # Suppression padding
        reconstructed = reconstructed[:h, :w]
        
        # Clip valeurs
        reconstructed = np.clip(reconstructed, 0, 255)
        
        return reconstructed.astype(np.uint8)
    
    @staticmethod
    def calculate_psnr(original: np.ndarray, compressed: np.ndarray) -> float:
        """
        Calcule le PSNR (Peak Signal-to-Noise Ratio)
        
        PSNR = 10 * log10(MAX² / MSE)
        MSE = (1/MN) Σ Σ [f(x,y) - f'(x,y)]²
        
        Args:
            original: Image originale
            compressed: Image compressée
            
        Returns:
            PSNR en dB
        """
        # MSE (Mean Squared Error)
        mse = np.mean((original.astype(float) - compressed.astype(float)) ** 2)
        
        if mse == 0:
            return float('inf')
        
        # PSNR
        max_pixel = 255.0
        psnr = 10 * np.log10((max_pixel ** 2) / mse)
        
        return psnr
    
    @staticmethod
    def calculate_compression_ratio(original: np.ndarray, 
                                   compressed_blocks: list) -> float:
        """
        Calcule le taux de compression
        
        Args:
            original: Image originale
            compressed_blocks: Blocs compressés
            
        Returns:
            Ratio de compression
        """
        # Taille originale (en bytes)
        original_size = original.size * original.itemsize
        
        # Taille compressée (estimation)
        # Compter coefficients non-nuls
        non_zero_count = sum(np.count_nonzero(block) for block in compressed_blocks)
        compressed_size = non_zero_count * 4  # 4 bytes par coefficient
        
        ratio = original_size / compressed_size if compressed_size > 0 else 0
        
        return ratio
    
    @staticmethod
    def compare_compression(image: np.ndarray, qualities: list = [10, 25, 50, 75, 90]):
        """
        Compare différents niveaux de qualité
        
        Args:
            image: Image originale
            qualities: Liste de qualités à tester
        """
        import matplotlib.pyplot as plt
        
        n = len(qualities)
        fig, axes = plt.subplots(2, n, figsize=(4*n, 8))
        
        for i, quality in enumerate(qualities):
            # Compression
            compressed_blocks, shape = ImageCompression.compress_image(image, quality)
            
            # Décompression
            decompressed = ImageCompression.decompress_image(
                compressed_blocks, shape, quality
            )
            
            # Métriques
            psnr = ImageCompression.calculate_psnr(image, decompressed)
            ratio = ImageCompression.calculate_compression_ratio(image, compressed_blocks)
            
            # Affichage
            axes[0, i].imshow(decompressed, cmap='gray')
            axes[0, i].set_title(f'Qualité {quality}')
            axes[0, i].axis('off')
            
            # Différence
            diff = np.abs(image.astype(float) - decompressed.astype(float))
            axes[1, i].imshow(diff, cmap='hot')
            axes[1, i].set_title(f'PSNR: {psnr:.2f} dB\nRatio: {ratio:.2f}x')
            axes[1, i].axis('off')
        
        plt.tight_layout()
        plt.show()


# Exemple d'utilisation
if __name__ == "__main__":
    import matplotlib.pyplot as plt
    
    # Image test
    test_image = np.random.randint(0, 255, (256, 256), dtype=np.uint8)
    
    # Compression
    compressed, shape = ImageCompression.compress_image(test_image, quality=50)
    
    # Décompression
    decompressed = ImageCompression.decompress_image(compressed, shape, quality=50)
    
    # PSNR
    psnr = ImageCompression.calculate_psnr(test_image, decompressed)
    print(f"PSNR: {psnr:.2f} dB")
    
    # Comparaison
    ImageCompression.compare_compression(test_image)
