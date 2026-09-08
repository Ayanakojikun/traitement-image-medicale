"""
DICOM Metadata Extractor

This module provides functionality to extract, validate, and anonymize DICOM metadata
for database storage. It integrates with pydicom for tag parsing and provides
HIPAA-compliant anonymization.
"""

import hashlib
import logging
import os
from datetime import datetime
from typing import Any, Dict, Optional

import pydicom
from pydicom.errors import InvalidDicomError


logger = logging.getLogger(__name__)


class MetadataExtractor:
    """Extracts and validates DICOM metadata for database storage"""
    
    # Valid DICOM modality codes
    VALID_MODALITIES = {
        'CT', 'MR', 'CR', 'DX', 'MG', 'US', 'PT', 'NM', 'XA', 'RF',
        'SC', 'OT', 'BI', 'CD', 'DD', 'DG', 'ES', 'LS', 'RG', 'ST',
        'TG', 'XC', 'OP', 'SM', 'AU', 'EPS', 'HC', 'HD', 'IO', 'IVUS',
        'KER', 'LEN', 'MR', 'OAM', 'OCT', 'OPM', 'OPT', 'OPV', 'PX',
        'REG', 'RESP', 'SEG', 'SR', 'SRF', 'STAIN', 'VA', 'DOC'
    }
    
    @staticmethod
    def extract_metadata(filepath: str) -> Dict[str, Any]:
        """
        Extract metadata from DICOM file
        
        Args:
            filepath: Path to DICOM file
            
        Returns:
            Dictionary with keys: patient_id, study_date, modality,
            series_description, series_number, dimensions, slice_thickness,
            pixel_spacing, window_center, window_width, file_path
            
        Raises:
            FileNotFoundError: If file doesn't exist
            InvalidDicomError: If file is not valid DICOM format
        """
        # Validate file exists
        if not os.path.exists(filepath):
            raise FileNotFoundError(f"DICOM file not found: {filepath}")
        
        # Load DICOM file
        try:
            dcm = pydicom.dcmread(filepath)
        except InvalidDicomError as e:
            raise InvalidDicomError(f"Invalid DICOM file: {filepath}") from e
        
        # Extract required fields with defaults
        patient_id = str(dcm.get('PatientID', 'UNKNOWN'))
        study_date = str(dcm.get('StudyDate', '19000101'))
        modality = str(dcm.get('Modality', 'OT'))
        series_description = str(dcm.get('SeriesDescription', ''))
        series_number = int(dcm.get('SeriesNumber', 0))
        
        # Log missing required tags
        if 'PatientID' not in dcm:
            logger.warning(f"Missing PatientID tag in {filepath}, using default 'UNKNOWN'")
        if 'StudyDate' not in dcm:
            logger.warning(f"Missing StudyDate tag in {filepath}, using default '19000101'")
        if 'Modality' not in dcm:
            logger.warning(f"Missing Modality tag in {filepath}, using default 'OT'")
        
        # Extract image dimensions from pixel array
        try:
            pixel_array = dcm.pixel_array
            image_height, image_width = pixel_array.shape[:2]
        except (AttributeError, ValueError) as e:
            logger.warning(f"Could not extract pixel array dimensions from {filepath}: {e}")
            image_width = int(dcm.get('Columns', 0))
            image_height = int(dcm.get('Rows', 0))
        
        # Extract optional fields with defaults
        slice_thickness = None
        if 'SliceThickness' in dcm:
            slice_thickness = float(dcm.SliceThickness)
        else:
            logger.warning(f"Missing SliceThickness tag in {filepath}, using default None")
        
        # Extract pixel spacing (returns tuple or None)
        pixel_spacing = None
        if 'PixelSpacing' in dcm:
            ps = dcm.PixelSpacing
            pixel_spacing = (float(ps[0]), float(ps[1]))
        else:
            logger.warning(f"Missing PixelSpacing tag in {filepath}, using default None")
        
        # Extract window center and width
        window_center = None
        if 'WindowCenter' in dcm:
            wc = dcm.WindowCenter
            # WindowCenter can be a list or single value
            window_center = float(wc[0]) if isinstance(wc, (list, tuple)) else float(wc)
        else:
            logger.warning(f"Missing WindowCenter tag in {filepath}, using default None")
        
        window_width = None
        if 'WindowWidth' in dcm:
            ww = dcm.WindowWidth
            # WindowWidth can be a list or single value
            window_width = float(ww[0]) if isinstance(ww, (list, tuple)) else float(ww)
        else:
            logger.warning(f"Missing WindowWidth tag in {filepath}, using default None")
        
        # Anonymize patient ID
        anonymized_patient_id = MetadataExtractor.anonymize_patient_id(patient_id)
        
        # Build metadata dictionary
        metadata = {
            'patient_id': anonymized_patient_id,
            'study_date': study_date,
            'modality': modality,
            'series_description': series_description,
            'series_number': series_number,
            'dimensions': (image_width, image_height),
            'slice_thickness': slice_thickness,
            'pixel_spacing': pixel_spacing,
            'window_center': window_center,
            'window_width': window_width,
            'file_path': os.path.abspath(filepath)
        }
        
        return metadata
    
    @staticmethod
    def anonymize_patient_id(patient_id: str) -> str:
        """
        Anonymize patient identifier using SHA-256 hash
        
        Args:
            patient_id: Original patient identifier
            
        Returns:
            Anonymized identifier (first 16 characters of SHA-256 hash)
        """
        # Create SHA-256 hash of patient ID
        hash_obj = hashlib.sha256(patient_id.encode('utf-8'))
        hash_hex = hash_obj.hexdigest()
        
        # Return first 16 characters
        return hash_hex[:16]
    
    @staticmethod
    def validate_metadata(metadata: Dict[str, Any]) -> bool:
        """
        Validate metadata conforms to DICOM standards
        
        Args:
            metadata: Extracted metadata dictionary
            
        Returns:
            True if valid, False otherwise
        """
        # Validate study_date format (YYYYMMDD)
        study_date = metadata.get('study_date', '')
        if not MetadataExtractor._validate_study_date(study_date):
            logger.error(f"Invalid study_date format: {study_date}")
            return False
        
        # Validate modality code
        modality = metadata.get('modality', '')
        if not MetadataExtractor._validate_modality(modality):
            logger.error(f"Invalid modality code: {modality}")
            return False
        
        # Validate dimensions are positive integers
        dimensions = metadata.get('dimensions', (0, 0))
        if not isinstance(dimensions, tuple) or len(dimensions) != 2:
            logger.error(f"Invalid dimensions format: {dimensions}")
            return False
        
        width, height = dimensions
        if not isinstance(width, int) or not isinstance(height, int):
            logger.error(f"Dimensions must be integers: {dimensions}")
            return False
        
        if width <= 0 or height <= 0:
            logger.error(f"Dimensions must be positive: {dimensions}")
            return False
        
        return True
    
    @staticmethod
    def _validate_study_date(study_date: str) -> bool:
        """
        Validate study date is in YYYYMMDD format with valid calendar date
        
        Args:
            study_date: Study date string
            
        Returns:
            True if valid, False otherwise
        """
        # Check format (8 digits)
        if not isinstance(study_date, str) or len(study_date) != 8:
            return False
        
        if not study_date.isdigit():
            return False
        
        # Parse and validate as calendar date
        try:
            year = int(study_date[0:4])
            month = int(study_date[4:6])
            day = int(study_date[6:8])
            
            # Validate date is valid
            datetime(year, month, day)
            return True
        except (ValueError, OverflowError):
            return False
    
    @staticmethod
    def _validate_modality(modality: str) -> bool:
        """
        Validate modality against DICOM standard codes
        
        Args:
            modality: Modality code string
            
        Returns:
            True if valid, False otherwise
        """
        return modality in MetadataExtractor.VALID_MODALITIES
