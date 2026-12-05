"""Test de fumée de l'interface : la fenêtre s'ouvre, charge une image et applique un traitement."""
import os
from pathlib import Path

import pytest

os.environ.setdefault("QT_QPA_PLATFORM", "offscreen")
QtWidgets = pytest.importorskip("PyQt5.QtWidgets")

SAMPLE = Path(__file__).resolve().parent.parent / "samples" / "ct_anonymise.dcm"


@pytest.fixture(scope="module")
def app():
    return QtWidgets.QApplication.instance() or QtWidgets.QApplication([])


def test_fenetre_charge_et_traite(app, monkeypatch):
    from gui.main_window import MedicalImageApp
    from src.histogram_ops import HistogramOperations

    errors = []
    monkeypatch.setattr(QtWidgets.QMessageBox, "warning", lambda *a: errors.append(a[2]))
    window = MedicalImageApp()
    window.load_file(str(SAMPLE))
    assert window.current_image is not None
    window.apply(HistogramOperations.equalize_histogram)
    window.compress()
    assert "PSNR" in window.statusBar().currentMessage()
    window.reset_image()
    assert window.current_image is window.original_image
    assert errors == []
