-- FavorBank MVP schema for phpMyAdmin (MySQL / MariaDB). Import via phpMyAdmin > Import.
CREATE DATABASE IF NOT EXISTS favorbank CHARACTER SET utf8mb4;
USE favorbank;

CREATE TABLE users (
  user_id VARCHAR(20) PRIMARY KEY, name VARCHAR(80) NOT NULL, email VARCHAR(120) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,            -- use PHP password_hash() / password_verify()
  role ENUM('user','admin') DEFAULT 'user', rating_score DECIMAL(3,2) NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE user_skills (user_id VARCHAR(20), skill VARCHAR(30), PRIMARY KEY (user_id, skill), FOREIGN KEY (user_id) REFERENCES users(user_id));
CREATE TABLE listings (
  listing_id VARCHAR(20) PRIMARY KEY, owner_id VARCHAR(20) NOT NULL, title VARCHAR(80), description VARCHAR(300),
  category VARCHAR(20), hours DECIMAL(5,2), price DECIMAL(10,2),   -- price = hours (BR-FB-03)
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (owner_id) REFERENCES users(user_id));
CREATE TABLE favor_transactions (
  txn_id VARCHAR(20) PRIMARY KEY, txn_ref VARCHAR(30) UNIQUE, listing_id VARCHAR(20), consumer_id VARCHAR(20), provider_id VARCHAR(20),
  amount DECIMAL(10,2), status ENUM('ESCROW_LOCKED','COMPLETED','DISPUTED','REFUNDED') DEFAULT 'ESCROW_LOCKED',
  consumer_confirmed TINYINT(1) DEFAULT 0, provider_confirmed TINYINT(1) DEFAULT 0, created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (listing_id) REFERENCES listings(listing_id));
CREATE TABLE system_ledgers (                      -- balance = SUM(credits) - SUM(debits) per account (BR-FB-10)
  entry_id BIGINT AUTO_INCREMENT PRIMARY KEY, debit_acc VARCHAR(40) NOT NULL, credit_acc VARCHAR(40) NOT NULL,
  amount DECIMAL(10,2) NOT NULL CHECK (amount > 0), txn_ref VARCHAR(30), note VARCHAR(60), created_at DATETIME DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE p2p_audit_logs (log_id BIGINT AUTO_INCREMENT PRIMARY KEY, event_type VARCHAR(30), detail VARCHAR(255), user_id VARCHAR(20), device_ip VARCHAR(45), created_at DATETIME DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE security_events (event_id BIGINT AUTO_INCREMENT PRIMARY KEY, event_type VARCHAR(30), mobile_no VARCHAR(20), failed_attempts INT DEFAULT 0, locked_until DATETIME NULL);
