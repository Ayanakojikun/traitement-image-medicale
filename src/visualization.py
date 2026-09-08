"""
Module 2: Visualisation 2D avec Zoom
Implémentation:
- Affichage images en niveaux de gris
- Zoom interactif
- Navigation entre slices
- Histogramme dynamique
"""

import numpy as np
import matplotlib.pyplot as plt
from matplotlib.widgets import Slider, Button
from matplotlib.backend_bases import MouseEvent
from typing import Optional, Tuple


class ImageViewer:
    """Visualiseur d'images 2D avec zoom et navigation"""
    
    def __init__(self, image: np.ndarray, title: str = "Image Viewer"):
        """
        Initialise le visualiseur
        
        Args:
            image: Image ou volume 3D
            title: Titre de la fenêtre
        """
        self.original_image = image
        self.current_slice = 0
        self.zoom_level = 1.0
        self.pan_x = 0
        self.pan_y = 0
        
        # Vérifier si volume 3D
        if len(image.shape) == 3:
            self.is_volume = True
            self.num_slices = image.shape[0]
            self.current_image = image[0]
        else:
            self.is_volume = False
            self.num_slices = 1
            self.current_image = image
        
        self.title = title
        self.setup_figure()
    
    def setup_figure(self):
        """Configure la figure matplotlib"""
        self.fig = plt.figure(figsize=(14, 8))
        
        # Grille de layout
        gs = self.fig.add_gridspec(2, 2, height_ratios=[3, 1], width_ratios=[3, 1])
        
        # Axes principaux
        self.ax_image = self.fig.add_subplot(gs[0, 0])
        self.ax_hist = self.fig.add_subplot(gs[0, 1])
        self.ax_controls = self.fig.add_subplot(gs[1, :])
        self.ax_controls.axis('off')
        
        # Affichage initial
        self.im = self.ax_image.imshow(self.current_image, cmap='gray', 
                                       vmin=0, vmax=255)
        self.ax_image.set_title(self.title)
        self.ax_image.axis('off')
        
        # Histogramme initial
        self.update_histogram()
        
        # Contrôles
        self.setup_controls()
        
        # Événements souris
        self.fig.canvas.mpl_connect('scroll_event', self.on_scroll)
        self.fig.canvas.mpl_connect('button_press_event', self.on_press)
        self.fig.canvas.mpl_connect('button_release_event', self.on_release)
        self.fig.canvas.mpl_connect('motion_notify_event', self.on_motion)
        
        self.dragging = False
        self.drag_start = None
    
    def setup_controls(self):
        """Configure les contrôles interactifs"""
        # Slider pour navigation slices (si volume 3D)
        if self.is_volume:
            ax_slice = plt.axes([0.2, 0.15, 0.6, 0.03])
            self.slice_slider = Slider(
                ax_slice, 'Slice', 0, self.num_slices - 1,
                valinit=0, valstep=1
            )
            self.slice_slider.on_changed(self.update_slice)
        
        # Boutons zoom
        ax_zoom_in = plt.axes([0.2, 0.08, 0.1, 0.04])
        ax_zoom_out = plt.axes([0.32, 0.08, 0.1, 0.04])
        ax_reset = plt.axes([0.44, 0.08, 0.1, 0.04])
        
        self.btn_zoom_in = Button(ax_zoom_in, 'Zoom +')
        self.btn_zoom_out = Button(ax_zoom_out, 'Zoom -')
        self.btn_reset = Button(ax_reset, 'Reset')
        
        self.btn_zoom_in.on_clicked(lambda event: self.zoom(1.2))
        self.btn_zoom_out.on_clicked(lambda event: self.zoom(0.8))
        self.btn_reset.on_clicked(lambda event: self.reset_view())
        
        # Affichage infos
        self.info_text = self.fig.text(0.6, 0.08, self.get_info_text(), 
                                       fontsize=10, family='monospace')
    
    def get_info_text(self) -> str:
        """Retourne le texte d'information"""
        info = f"Dimensions: {self.current_image.shape}\n"
        info += f"Min: {self.current_image.min():.1f}, Max: {self.current_image.max():.1f}\n"
        info += f"Moyenne: {self.current_image.mean():.1f}, Écart-type: {self.current_image.std():.1f}\n"
        info += f"Zoom: {self.zoom_level:.2f}x"
        if self.is_volume:
            info += f", Slice: {self.current_slice + 1}/{self.num_slices}"
        return info
    
    def update_slice(self, val):
        """Met à jour la slice affichée"""
        self.current_slice = int(val)
        self.current_image = self.original_image[self.current_slice]
        self.im.set_data(self.current_image)
        self.update_histogram()
        self.info_text.set_text(self.get_info_text())
        self.fig.canvas.draw_idle()
    
    def update_histogram(self):
        """Met à jour l'histogramme"""
        self.ax_hist.clear()
        self.ax_hist.hist(self.current_image.flatten(), bins=256, 
                         color='blue', alpha=0.7, range=(0, 255))
        self.ax_hist.set_title('Histogramme')
        self.ax_hist.set_xlabel('Niveau de gris')
        self.ax_hist.set_ylabel('Fréquence')
        self.ax_hist.grid(True, alpha=0.3)
    
    def zoom(self, factor: float):
        """Applique un zoom"""
        self.zoom_level *= factor
        self.update_view()
    
    def reset_view(self):
        """Réinitialise la vue"""
        self.zoom_level = 1.0
        self.pan_x = 0
        self.pan_y = 0
        self.update_view()
    
    def update_view(self):
        """Met à jour la vue avec zoom et pan"""
        h, w = self.current_image.shape
        
        # Calcul limites avec zoom
        x_center = w / 2 + self.pan_x
        y_center = h / 2 + self.pan_y
        
        x_range = w / (2 * self.zoom_level)
        y_range = h / (2 * self.zoom_level)
        
        xlim = [x_center - x_range, x_center + x_range]
        ylim = [y_center + y_range, y_center - y_range]
        
        self.ax_image.set_xlim(xlim)
        self.ax_image.set_ylim(ylim)
        
        self.info_text.set_text(self.get_info_text())
        self.fig.canvas.draw_idle()
    
    def on_scroll(self, event: MouseEvent):
        """Gestion du scroll pour zoom"""
        if event.inaxes == self.ax_image:
            if event.button == 'up':
                self.zoom(1.1)
            elif event.button == 'down':
                self.zoom(0.9)
    
    def on_press(self, event: MouseEvent):
        """Gestion du clic souris"""
        if event.inaxes == self.ax_image and event.button == 1:
            self.dragging = True
            self.drag_start = (event.xdata, event.ydata)
    
    def on_release(self, event: MouseEvent):
        """Gestion du relâchement souris"""
        self.dragging = False
        self.drag_start = None
    
    def on_motion(self, event: MouseEvent):
        """Gestion du mouvement souris (pan)"""
        if self.dragging and event.inaxes == self.ax_image and self.drag_start:
            dx = event.xdata - self.drag_start[0]
            dy = event.ydata - self.drag_start[1]
            
            self.pan_x += dx
            self.pan_y += dy
            
            self.update_view()
            self.drag_start = (event.xdata, event.ydata)
    
    def show(self):
        """Affiche la fenêtre"""
        plt.show()


def quick_view(image: np.ndarray, title: str = "Image"):
    """Affichage rapide d'une image"""
    plt.figure(figsize=(10, 8))
    plt.imshow(image, cmap='gray')
    plt.title(title)
    plt.colorbar()
    plt.axis('off')
    plt.show()


def compare_images(images: list, titles: list, cmap: str = 'gray'):
    """Compare plusieurs images côte à côte"""
    n = len(images)
    fig, axes = plt.subplots(1, n, figsize=(5*n, 5))
    
    if n == 1:
        axes = [axes]
    
    for i, (img, title) in enumerate(zip(images, titles)):
        axes[i].imshow(img, cmap=cmap)
        axes[i].set_title(title)
        axes[i].axis('off')
    
    plt.tight_layout()
    plt.show()


# Exemple d'utilisation
if __name__ == "__main__":
    # Image test
    test_image = np.random.randint(0, 255, (512, 512), dtype=np.uint8)
    
    # Visualisation
    viewer = ImageViewer(test_image, "Test Image")
    viewer.show()
