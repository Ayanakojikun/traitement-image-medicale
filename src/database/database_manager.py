"""
Database manager for DICOM metadata storage and retrieval.

This module provides the DatabaseManager class which handles SQL database operations
for DICOM metadata, supporting SQLite, PostgreSQL, and MySQL backends.
"""

import logging
import time
import os
from typing import Dict, Any, List, Optional, Tuple
from datetime import datetime
from sqlalchemy import (
    create_engine, Table, Column, Integer, String, Float, DateTime, 
    MetaData, Index, UniqueConstraint, text, select, and_, or_
)
from sqlalchemy.engine import Engine
from sqlalchemy.exc import SQLAlchemyError, OperationalError
from sqlalchemy.pool import QueuePool

logger = logging.getLogger(__name__)


class DatabaseManager:
    """Manages SQL database operations for DICOM metadata"""
    
    def __init__(self, connection_string: str, backend: str = 'sqlite'):
        """
        Initialize database manager
        
        Args:
            connection_string: Database connection string
            backend: Database type ('sqlite', 'postgresql', 'mysql')
        
        Raises:
            ValueError: If backend is not supported
        """
        if backend not in ['sqlite', 'postgresql', 'mysql']:
            raise ValueError(f"Unsupported backend: {backend}. Must be 'sqlite', 'postgresql', or 'mysql'")
        
        self.connection_string = connection_string
        self.backend = backend
        self.metadata = MetaData()
        self.engine: Optional[Engine] = None
        self._max_retries = 3
        self._retry_backoff_base = 2.0
        
        # Create engine with connection pooling
        self._create_engine()
        
        # Define table schema
        self._define_schema()
    
    def _create_engine(self):
        """Create SQLAlchemy engine with connection pooling"""
        try:
            if self.backend == 'sqlite':
                # SQLite doesn't support connection pooling in the same way
                self.engine = create_engine(
                    self.connection_string,
                    echo=False
                )
            else:
                # PostgreSQL and MySQL support connection pooling
                self.engine = create_engine(
                    self.connection_string,
                    poolclass=QueuePool,
                    pool_size=10,
                    max_overflow=0,
                    echo=False
                )
            logger.info(f"Database engine created for {self.backend}")
        except Exception as e:
            logger.error(f"Failed to create database engine: {e}")
            raise
    
    def _define_schema(self):
        """Define the dicom_images table schema"""
        self.dicom_images = Table(
            'dicom_images',
            self.metadata,
            Column('id', Integer, primary_key=True, autoincrement=True),
            Column('patient_id', String(64), nullable=False),
            Column('study_date', String(8), nullable=False),
            Column('modality', String(16), nullable=False),
            Column('series_description', String(255)),
            Column('series_number', Integer),
            Column('image_width', Integer),
            Column('image_height', Integer),
            Column('slice_thickness', Float),
            Column('pixel_spacing_x', Float),
            Column('pixel_spacing_y', Float),
            Column('window_center', Float),
            Column('window_width', Float),
            Column('file_path', String(512), nullable=False),
            Column('import_timestamp', DateTime, default=datetime.utcnow),
            UniqueConstraint('patient_id', 'study_date', 'series_number', 
                           name='uq_patient_study_series'),
            Index('idx_patient_id', 'patient_id'),
            Index('idx_study_date', 'study_date'),
            Index('idx_modality', 'modality')
        )

    def create_schema(self) -> bool:
        """
        Create database schema if it doesn't exist
        
        Returns:
            True if schema created or already exists
        
        Raises:
            SQLAlchemyError: If schema creation fails
        """
        try:
            # Check if table already exists
            inspector = self.engine.dialect.get_inspector(self.engine)
            if 'dicom_images' in inspector.get_table_names():
                logger.info("Schema already exists, verifying compatibility")
                # Verify schema compatibility by checking key columns
                columns = {col['name'] for col in inspector.get_columns('dicom_images')}
                required_columns = {
                    'id', 'patient_id', 'study_date', 'modality', 'series_description',
                    'series_number', 'image_width', 'image_height', 'file_path', 'import_timestamp'
                }
                if not required_columns.issubset(columns):
                    missing = required_columns - columns
                    raise ValueError(f"Schema incompatible: missing columns {missing}")
                logger.info("Schema verification successful")
                return True
            
            # Create tables
            self.metadata.create_all(self.engine)
            logger.info("Database schema created successfully")
            return True
            
        except Exception as e:
            logger.error(f"Failed to create schema: {e}")
            raise
    
    def insert_image_record(self, metadata: Dict[str, Any]) -> int:
        """
        Insert or update image record
        
        Args:
            metadata: Metadata dictionary from MetadataExtractor
            
        Returns:
            Record ID of inserted/updated record
            
        Raises:
            ValueError: If file_path doesn't exist or metadata is invalid
            SQLAlchemyError: If database transaction fails
        """
        # Validate file path exists
        file_path = metadata.get('file_path')
        if not file_path or not os.path.exists(file_path):
            raise ValueError(f"File path does not exist: {file_path}")
        
        # Extract dimensions tuple if present
        dimensions = metadata.get('dimensions', (None, None))
        image_width = dimensions[0] if dimensions and len(dimensions) > 0 else None
        image_height = dimensions[1] if dimensions and len(dimensions) > 1 else None
        
        # Extract pixel spacing tuple if present
        pixel_spacing = metadata.get('pixel_spacing', (None, None))
        pixel_spacing_x = pixel_spacing[0] if pixel_spacing and len(pixel_spacing) > 0 else None
        pixel_spacing_y = pixel_spacing[1] if pixel_spacing and len(pixel_spacing) > 1 else None
        
        # Prepare record data
        record_data = {
            'patient_id': metadata.get('patient_id'),
            'study_date': metadata.get('study_date'),
            'modality': metadata.get('modality'),
            'series_description': metadata.get('series_description'),
            'series_number': metadata.get('series_number'),
            'image_width': image_width,
            'image_height': image_height,
            'slice_thickness': metadata.get('slice_thickness'),
            'pixel_spacing_x': pixel_spacing_x,
            'pixel_spacing_y': pixel_spacing_y,
            'window_center': metadata.get('window_center'),
            'window_width': metadata.get('window_width'),
            'file_path': file_path,
            'import_timestamp': datetime.utcnow()
        }
        
        try:
            with self.engine.begin() as conn:
                # Check if record exists (same patient_id, study_date, series_number)
                select_stmt = select(self.dicom_images).where(
                    and_(
                        self.dicom_images.c.patient_id == record_data['patient_id'],
                        self.dicom_images.c.study_date == record_data['study_date'],
                        self.dicom_images.c.series_number == record_data['series_number']
                    )
                )
                result = conn.execute(select_stmt).fetchone()
                
                if result:
                    # Update existing record
                    record_id = result[0]  # id is first column
                    update_stmt = (
                        self.dicom_images.update()
                        .where(self.dicom_images.c.id == record_id)
                        .values(**record_data)
                    )
                    conn.execute(update_stmt)
                    logger.info(f"Updated existing record with id={record_id}")
                    return record_id
                else:
                    # Insert new record
                    insert_stmt = self.dicom_images.insert().values(**record_data)
                    result = conn.execute(insert_stmt)
                    record_id = result.inserted_primary_key[0]
                    logger.info(f"Inserted new record with id={record_id}")
                    return record_id
                    
        except Exception as e:
            logger.error(f"Failed to insert/update record: {e}")
            raise

    def query_images(self,
                     patient_id: Optional[str] = None,
                     date_range: Optional[Tuple[str, str]] = None,
                     modality: Optional[str] = None,
                     series_description: Optional[str] = None) -> List[Dict]:
        """
        Query images by criteria
        
        Args:
            patient_id: Filter by patient ID
            date_range: Tuple of (start_date, end_date) in YYYYMMDD format
            modality: Filter by modality code
            series_description: Filter by series description (partial match)
            
        Returns:
            List of matching records sorted by study_date
        """
        try:
            # Build query with filters
            conditions = []
            
            if patient_id:
                conditions.append(self.dicom_images.c.patient_id == patient_id)
            
            if date_range:
                start_date, end_date = date_range
                conditions.append(self.dicom_images.c.study_date >= start_date)
                conditions.append(self.dicom_images.c.study_date <= end_date)
            
            if modality:
                conditions.append(self.dicom_images.c.modality == modality)
            
            if series_description:
                # Partial match for series description
                conditions.append(
                    self.dicom_images.c.series_description.like(f'%{series_description}%')
                )
            
            # Build select statement
            if conditions:
                select_stmt = select(self.dicom_images).where(and_(*conditions))
            else:
                select_stmt = select(self.dicom_images)
            
            # Add ordering by study_date
            select_stmt = select_stmt.order_by(self.dicom_images.c.study_date.asc())
            
            # Execute query
            with self.engine.connect() as conn:
                result = conn.execute(select_stmt)
                rows = result.fetchall()
            
            # Convert to list of dictionaries and validate file paths
            records = []
            for row in rows:
                record = {
                    'id': row[0],
                    'patient_id': row[1],
                    'study_date': row[2],
                    'modality': row[3],
                    'series_description': row[4],
                    'series_number': row[5],
                    'image_width': row[6],
                    'image_height': row[7],
                    'slice_thickness': row[8],
                    'pixel_spacing_x': row[9],
                    'pixel_spacing_y': row[10],
                    'window_center': row[11],
                    'window_width': row[12],
                    'file_path': row[13],
                    'import_timestamp': row[14]
                }
                
                # Validate file path exists
                if os.path.exists(record['file_path']):
                    records.append(record)
                else:
                    logger.warning(f"File path does not exist: {record['file_path']}")
            
            logger.info(f"Query returned {len(records)} records")
            return records
            
        except Exception as e:
            logger.error(f"Query failed: {e}")
            raise
    
    def _reconnect_with_backoff(self) -> bool:
        """
        Attempt reconnection with exponential backoff
        
        Returns:
            True if reconnection successful, False otherwise
        """
        for attempt in range(self._max_retries):
            try:
                logger.info(f"Reconnection attempt {attempt + 1}/{self._max_retries}")
                
                # Dispose of old engine
                if self.engine:
                    self.engine.dispose()
                
                # Create new engine
                self._create_engine()
                
                # Test connection
                with self.engine.connect() as conn:
                    conn.execute(text("SELECT 1"))
                
                logger.info("Reconnection successful")
                return True
                
            except Exception as e:
                logger.error(f"Reconnection attempt {attempt + 1} failed: {e}")
                if attempt < self._max_retries - 1:
                    sleep_time = self._retry_backoff_base ** attempt
                    logger.info(f"Waiting {sleep_time} seconds before retry")
                    time.sleep(sleep_time)
        
        logger.error("All reconnection attempts failed")
        return False
    
    def close(self):
        """Close database connections"""
        try:
            if self.engine:
                self.engine.dispose()
                logger.info("Database connections closed")
        except Exception as e:
            logger.error(f"Error closing database connections: {e}")
