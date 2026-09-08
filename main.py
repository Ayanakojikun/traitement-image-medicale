"""
Entry point for DICOM Medical Image Processing Application
"""

import sys
from PyQt5.QtWidgets import QApplication
from gui.main_window import MedicalImageApp

def main():
    """Launch the application"""
    app = QApplication(sys.argv)
    window = MedicalImageApp()
    window.show()
    sys.exit(app.exec_())

if __name__ == '__main__':
    main()
