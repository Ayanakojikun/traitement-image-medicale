"""
Batch Processor

This module provides the BatchProcessor class which handles batch directory import
operations, providing resilient processing of multiple DICOM files with progress reporting.
"""

import logging
from typing import Dict, Optional, Callable

from src.database.database_manager import DatabaseManager
from src.database.dicom_importer import DICOMImporter


logger = logging.getLogger(__name__)


class BatchProcessor:
    """Handles batch directory import operations"""
    
    def __init__(self, db_manager: DatabaseManager):
        """
        Initialize batch processor
        
        Args:
            db_manager: DatabaseManager instance
        """
        self.db_manager = db_manager
        self.importer = DICOMImporter(db_manager)
        logger.info("BatchProcessor initialized")

    def import_directory(self, 
                        directory: str,
                        progress_callback: Optional[Callable[[int, int], None]] = None) -> Dict[str, int]:
        """
        Import all DICOM files from directory recursively
        
        Args:
            directory: Root directory path
            progress_callback: Optional callback function(current, total)
            
        Returns:
            Dictionary with keys: 'total', 'success', 'failed'
        """
        import os
        import time
        
        logger.info(f"Starting batch import from directory: {directory}")
        
        # Validate directory exists
        if not os.path.exists(directory):
            error_msg = f"Directory not found: {directory}"
            logger.error(error_msg)
            return {'total': 0, 'success': 0, 'failed': 0}
        
        if not os.path.isdir(directory):
            error_msg = f"Path is not a directory: {directory}"
            logger.error(error_msg)
            return {'total': 0, 'success': 0, 'failed': 0}
        
        # Recursively scan directory for DICOM files
        dicom_files = []
        for root, dirs, files in os.walk(directory):
            for file in files:
                filepath = os.path.join(root, file)
                # Consider files with common DICOM extensions or no extension
                if file.lower().endswith(('.dcm', '.dicom', '.dic')) or '.' not in file:
                    dicom_files.append(filepath)
        
        total_files = len(dicom_files)
        logger.info(f"Found {total_files} potential DICOM files")
        
        if total_files == 0:
            logger.warning(f"No DICOM files found in directory: {directory}")
            return {'total': 0, 'success': 0, 'failed': 0}
        
        # Track success and failure counts
        success_count = 0
        failed_count = 0
        start_time = time.time()
        
        # Process each file
        for idx, filepath in enumerate(dicom_files, start=1):
            try:
                success, message = self.importer.import_file(filepath)
                if success:
                    success_count += 1
                else:
                    failed_count += 1
                    logger.error(f"Failed to import {filepath}: {message}")
            except Exception as e:
                # Continue processing on individual file failures
                failed_count += 1
                logger.error(f"Exception while importing {filepath}: {str(e)}")
            
            # Invoke progress callback every 10 files
            if progress_callback and (idx % 10 == 0 or idx == total_files):
                try:
                    progress_callback(idx, total_files)
                except Exception as e:
                    logger.error(f"Error in progress callback: {str(e)}")
        
        elapsed_time = time.time() - start_time
        files_per_minute = (total_files / elapsed_time) * 60 if elapsed_time > 0 else 0
        
        logger.info(
            f"Batch import completed: {success_count} succeeded, {failed_count} failed, "
            f"{total_files} total in {elapsed_time:.2f}s ({files_per_minute:.1f} files/min)"
        )
        
        # Check performance requirement (100 files per minute)
        if total_files >= 10 and files_per_minute < 100:
            logger.warning(
                f"Batch import throughput {files_per_minute:.1f} files/min "
                f"is below target of 100 files/min"
            )
        
        return {
            'total': total_files,
            'success': success_count,
            'failed': failed_count
        }
