-- Update remarks column to allow longer text
-- Run this in phpMyAdmin or MySQL command line

ALTER TABLE intellectual_properties 
MODIFY COLUMN remarks TEXT;

-- This changes remarks from VARCHAR(255) to TEXT which can hold up to 65,535 characters
