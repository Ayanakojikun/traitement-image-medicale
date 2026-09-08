"""
DICOM Importer

This module provides the DICOMImporter class which handles single file DICOM import
operations, coordinating MetadataExtractor and DatabaseManager.
"""

import logging
from typing import Tuple

from src.database.metadata_extractor import MetadataExtractor
from src.database.database_manager import DatabaseManager


logger = logging.getLogger(__name__)


class DICOMImporter:
    """Handles single file DICOM import operations"""
    
    def __init__(self, db_manager: DatabaseManager):
        """
        Initialize importer
        
        Args:
            db_manager: DatabaseManager instance
        """
        self.db_manager = db_manager
        self.extractor = MetadataExtractor()
        logger.info("DICOMImporter initialized")

    def import_file(self, filepath: str) -> Tuple[bool, str]:
        """
        Import single DICOM file
        
        Args:
            filepath: Path to DICOM file
            
        Returns:
            Tuple of (success: bool, message: str)
        """
        import os
        import time
        from pydicom.errors import InvalidDicomError
        
        start_time = time.time()
        
        try:
            # Validate file path exists
            if not os.path.exists(filepath):
                error_msg = f"File not found: {filepath}"
                logger.error(error_msg)
                return (False, error_msg)
            
            # Validate file is DICOM format by attempting to extract metadata
            try:
                metadata = self.extractor.extract_metadata(filepath)
            except InvalidDicomError as e:
                error_msg = f"Invalid DICOM file: {filepath}"
                logger.error(error_msg)
                return (False, error_msg)
            except FileNotFoundError as e:
                error_msg = f"File not found: {filepath}"
                logger.error(error_msg)
                return (False, error_msg)
            
            # Validate metadata
            if not self.extractor.validate_metadata(metadata):
                error_msg = f"Invalid metadata in file: {filepath}"
                logger.error(error_msg)
                return (False, error_msg)
            
            # Insert record using DatabaseManager
            try:
                record_id = self.db_manager.insert_image_record(metadata)
                elapsed_time = time.time() - start_time
                
                # Check performance requirement (500ms for files under 100MB)
                file_size = os.path.getsize(filepath)
                if file_size < 100 * 1024 * 1024 and elapsed_time > 0.5:
                    logger.warning(
                        f"Import took {elapsed_time:.3f}s for {file_size / (1024*1024):.2f}MB file "
                        f"(exceeds 500ms requirement)"
                    )
                
                success_msg = f"Successfully imported {filepath} (record_id={record_id}, time={elapsed_time:.3f}s)"
                logger.info(success_msg)
                return (True, success_msg)
                
            except Exception as e:
                error_msg = f"Database error while importing {filepath}: {str(e)}"
                logger.error(error_msg)
                return (False, error_msg)
        
        except Exception as e:
            error_msg = f"Unexpected error importing {filepath}: {str(e)}"
            logger.error(error_msg)
            return (False, error_msg)
