"""
DICOM Database Import Module

This module provides SQL database capabilities for DICOM metadata storage and retrieval.
It integrates with the existing DICOMLoader to provide persistent, queryable storage
of DICOM metadata while maintaining file references for image processing workflows.

Main Components:
- MetadataExtractor: Extracts and validates DICOM metadata
- DatabaseManager: Manages SQL database operations and schema
- DICOMImporter: Handles single file import operations
- BatchProcessor: Handles batch directory import operations
"""

# Main classes will be imported here as they are implemented
from .metadata_extractor import MetadataExtractor
from .database_manager import DatabaseManager
from .dicom_importer import DICOMImporter
# from .batch_processor import BatchProcessor

__version__ = "0.1.0"
__all__ = ['MetadataExtractor', 'DatabaseManager', 'DICOMImporter']

# Classes will be added to __all__ as they are implemented
