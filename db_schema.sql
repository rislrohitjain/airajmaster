drop database if exists airajmaster;
CREATE DATABASE IF NOT EXISTS airajmaster;
USE airajmaster;

-- 1. Main Master Data Table
-- Stores the raw text and JSON data scraped from the web.
CREATE TABLE IF NOT EXISTS master_data (
    id INT AUTO_INCREMENT PRIMARY KEY,
    source_url VARCHAR(255),
    category VARCHAR(100),       -- e.g., 'VILLAGE', 'PINCODE'
    content_text TEXT,           -- Searchable text (e.g., "Ajmer Kekri Village Name")
    raw_json JSON,               -- Full row data for precise programmatic access
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FULLTEXT(content_text),      -- Fast keyword search index
    INDEX idx_category (category) -- Fast filtering by category
) ENGINE=InnoDB;

-- 2. Embeddings Table
-- Stores the vector math representation of the text.
CREATE TABLE IF NOT EXISTS data_embeddings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    master_id INT,
    embedding BLOB,              -- Storing vector as binary data for efficiency
    FOREIGN KEY (master_id) REFERENCES master_data(id) ON DELETE CASCADE
) ENGINE=InnoDB;