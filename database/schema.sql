-- ============================================================
-- StudioHub — Database Schema
-- نظام حجز وإدارة جلسات التصوير
-- Information Systems Analysis and Design — university project
-- 15 tables, InnoDB, utf8mb4, FK + UNIQUE + ENUM/CHECK + indexes
-- ============================================================

CREATE DATABASE IF NOT EXISTS studiohub
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE studiohub;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS AUDIT_LOG;
DROP TABLE IF EXISTS NOTIFICATION;
DROP TABLE IF EXISTS REVIEW;
DROP TABLE IF EXISTS SESSION_DELIVERY;
DROP TABLE IF EXISTS PAYMENT;
DROP TABLE IF EXISTS BOOKING_EQUIPMENT;
DROP TABLE IF EXISTS BOOKING;
DROP TABLE IF EXISTS EQUIPMENT;
DROP TABLE IF EXISTS PHOTOGRAPHER_SCHEDULE;
DROP TABLE IF EXISTS PHOTOGRAPHER;
DROP TABLE IF EXISTS SPECIALTY;
DROP TABLE IF EXISTS PACKAGE;
DROP TABLE IF EXISTS STUDIO;
DROP TABLE IF EXISTS CLIENT;
DROP TABLE IF EXISTS USER_ACCOUNT;
DROP TABLE IF EXISTS SETTINGS;

SET FOREIGN_KEY_CHECKS = 1;

-- ------------------------------------------------------------
-- 1. USER_ACCOUNT — accounts & RBAC role
-- ------------------------------------------------------------
CREATE TABLE USER_ACCOUNT (
  UserID       INT AUTO_INCREMENT PRIMARY KEY,
  Username     VARCHAR(100) NOT NULL UNIQUE,
  PasswordHash VARCHAR(255) NOT NULL,
  Role         ENUM('client','frontdesk','photographer','manager','admin') NOT NULL,
  FullName     VARCHAR(150) NOT NULL,
  IsActive     TINYINT(1) NOT NULL DEFAULT 1,
  CreatedAt    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_user_role (Role),
  INDEX idx_user_username (Username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 2. CLIENT — 1:1 with USER_ACCOUNT
-- ------------------------------------------------------------
CREATE TABLE CLIENT (
  ClientID   INT AUTO_INCREMENT PRIMARY KEY,
  UserID     INT NOT NULL UNIQUE,
  FullName   VARCHAR(150) NOT NULL,
  Phone      VARCHAR(20) NOT NULL UNIQUE,
  Email      VARCHAR(100) NULL,
  City       VARCHAR(100) NULL,
  District   VARCHAR(100) NULL,
  CreatedAt  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_client_user FOREIGN KEY (UserID)
    REFERENCES USER_ACCOUNT(UserID) ON DELETE CASCADE,
  INDEX idx_client_phone (Phone),
  INDEX idx_client_user (UserID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 3. STUDIO
-- ------------------------------------------------------------
CREATE TABLE STUDIO (
  StudioID   INT AUTO_INCREMENT PRIMARY KEY,
  StudioName VARCHAR(150) NOT NULL,
  Category   ENUM('Portrait','Video','Product') NOT NULL,
  AreaSqM    DECIMAL(8,2) NULL,
  HourlyRate DECIMAL(12,2) NOT NULL,
  Status     ENUM('Available','Maintenance') NOT NULL DEFAULT 'Available',
  INDEX idx_studio_category (Category),
  INDEX idx_studio_status (Status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 4. PACKAGE
-- ------------------------------------------------------------
CREATE TABLE PACKAGE (
  PackageID        INT AUTO_INCREMENT PRIMARY KEY,
  PackageName      VARCHAR(150) NOT NULL,
  DurationHours    DECIMAL(5,2) NOT NULL,
  EditedPhotosCount INT NOT NULL DEFAULT 0,
  BasePrice        DECIMAL(12,2) NOT NULL,
  IsActive         TINYINT(1) NOT NULL DEFAULT 1,
  INDEX idx_package_active (IsActive)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 5. SPECIALTY
-- ------------------------------------------------------------
CREATE TABLE SPECIALTY (
  SpecialtyID   INT AUTO_INCREMENT PRIMARY KEY,
  SpecialtyTitle VARCHAR(150) NOT NULL,
  Description   TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 6. PHOTOGRAPHER
-- ------------------------------------------------------------
CREATE TABLE PHOTOGRAPHER (
  PhotographerID INT AUTO_INCREMENT PRIMARY KEY,
  UserID         INT NULL,
  SpecialtyID    INT NULL,
  FullName       VARCHAR(150) NOT NULL,
  ExperienceYears INT NOT NULL DEFAULT 0,
  HourlyRate     DECIMAL(12,2) NOT NULL,
  Status         ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  CONSTRAINT fk_photo_user FOREIGN KEY (UserID)
    REFERENCES USER_ACCOUNT(UserID) ON DELETE SET NULL,
  CONSTRAINT fk_photo_specialty FOREIGN KEY (SpecialtyID)
    REFERENCES SPECIALTY(SpecialtyID) ON DELETE SET NULL,
  INDEX idx_photo_user (UserID),
  INDEX idx_photo_specialty (SpecialtyID),
  INDEX idx_photo_status (Status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 7. PHOTOGRAPHER_SCHEDULE
-- ------------------------------------------------------------
CREATE TABLE PHOTOGRAPHER_SCHEDULE (
  ScheduleID   INT AUTO_INCREMENT PRIMARY KEY,
  PhotographerID INT NOT NULL,
  WorkDate     DATE NOT NULL,
  StartTime    TIME NOT NULL,
  EndTime      TIME NOT NULL,
  IsAvailable  TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT fk_sched_photo FOREIGN KEY (PhotographerID)
    REFERENCES PHOTOGRAPHER(PhotographerID) ON DELETE CASCADE,
  INDEX idx_sched_photo_date (PhotographerID, WorkDate),
  INDEX idx_sched_date (WorkDate)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 8. EQUIPMENT
-- ------------------------------------------------------------
CREATE TABLE EQUIPMENT (
  EquipmentID   INT AUTO_INCREMENT PRIMARY KEY,
  ItemName      VARCHAR(150) NOT NULL,
  Category      ENUM('Lighting','Lens','Backdrop') NOT NULL,
  TotalQty      INT NOT NULL,
  DailyRate     DECIMAL(12,2) NOT NULL,
  ConditionStatus VARCHAR(50) NULL DEFAULT 'Good',
  INDEX idx_equipment_category (Category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 9. BOOKING
-- ------------------------------------------------------------
CREATE TABLE BOOKING (
  BookingID      INT AUTO_INCREMENT PRIMARY KEY,
  ClientID       INT NOT NULL,
  StudioID       INT NOT NULL,
  PackageID      INT NOT NULL,
  PhotographerID INT NOT NULL,
  SessionDate    DATE NOT NULL,
  StartTime      TIME NOT NULL,
  EndTime        TIME NOT NULL,
  TotalAmount    DECIMAL(12,2) NOT NULL,
  Status         ENUM('Pending','Confirmed','CheckedIn','Completed','Cancelled') NOT NULL DEFAULT 'Pending',
  QRCodeRef      VARCHAR(50) NULL UNIQUE,
  HoldExpiresAt  DATETIME NULL,
  CancelReason   VARCHAR(255) NULL,
  IsSample       TINYINT(1) NOT NULL DEFAULT 0,
  CreatedBy      INT NULL,
  CreatedAt      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_booking_client FOREIGN KEY (ClientID)
    REFERENCES CLIENT(ClientID),
  CONSTRAINT fk_booking_studio FOREIGN KEY (StudioID)
    REFERENCES STUDIO(StudioID),
  CONSTRAINT fk_booking_package FOREIGN KEY (PackageID)
    REFERENCES PACKAGE(PackageID),
  CONSTRAINT fk_booking_photographer FOREIGN KEY (PhotographerID)
    REFERENCES PHOTOGRAPHER(PhotographerID),
  CONSTRAINT fk_booking_createdby FOREIGN KEY (CreatedBy)
    REFERENCES USER_ACCOUNT(UserID) ON DELETE SET NULL,
  CONSTRAINT chk_booking_time CHECK (EndTime > StartTime),
  INDEX idx_booking_date_status (SessionDate, Status),
  INDEX idx_booking_client (ClientID),
  INDEX idx_booking_studio_date (StudioID, SessionDate),
  INDEX idx_booking_photographer_date (PhotographerID, SessionDate),
  INDEX idx_booking_qr (QRCodeRef)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 10. BOOKING_EQUIPMENT — M:N between BOOKING and EQUIPMENT
-- ------------------------------------------------------------
CREATE TABLE BOOKING_EQUIPMENT (
  BookingEquipID INT AUTO_INCREMENT PRIMARY KEY,
  BookingID      INT NOT NULL,
  EquipmentID    INT NOT NULL,
  Quantity       INT NOT NULL,
  RentalFee      DECIMAL(12,2) NOT NULL,
  CONSTRAINT fk_be_booking FOREIGN KEY (BookingID)
    REFERENCES BOOKING(BookingID) ON DELETE CASCADE,
  CONSTRAINT fk_be_equipment FOREIGN KEY (EquipmentID)
    REFERENCES EQUIPMENT(EquipmentID),
  CONSTRAINT chk_be_qty CHECK (Quantity > 0),
  UNIQUE KEY uq_be_booking_equipment (BookingID, EquipmentID),
  INDEX idx_be_equipment (EquipmentID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 11. PAYMENT
-- ------------------------------------------------------------
CREATE TABLE PAYMENT (
  PaymentID   INT AUTO_INCREMENT PRIMARY KEY,
  BookingID   INT NOT NULL,
  PaymentType ENUM('Deposit','Balance','Refund') NOT NULL,
  Method      ENUM('Card','Wallet','Cash') NOT NULL,
  Amount      DECIMAL(12,2) NOT NULL,
  ReceiptNo   VARCHAR(50) NOT NULL UNIQUE,
  PaidAt      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  RecordedBy  INT NULL,
  CONSTRAINT fk_payment_booking FOREIGN KEY (BookingID)
    REFERENCES BOOKING(BookingID) ON DELETE CASCADE,
  CONSTRAINT fk_payment_recordedby FOREIGN KEY (RecordedBy)
    REFERENCES USER_ACCOUNT(UserID) ON DELETE SET NULL,
  CONSTRAINT chk_payment_amount CHECK (Amount > 0),
  INDEX idx_payment_booking (BookingID),
  INDEX idx_payment_paidat (PaidAt),
  INDEX idx_payment_receipt (ReceiptNo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 12. SESSION_DELIVERY — 1:1 with BOOKING
-- ------------------------------------------------------------
CREATE TABLE SESSION_DELIVERY (
  DeliveryID     INT AUTO_INCREMENT PRIMARY KEY,
  BookingID      INT NOT NULL UNIQUE,
  CheckInTime    DATETIME NULL,
  SessionNotes   TEXT NULL,
  GalleryURL     VARCHAR(500) NULL,
  DeliveryStatus ENUM('Editing','Ready','Delivered') NOT NULL DEFAULT 'Editing',
  CONSTRAINT fk_delivery_booking FOREIGN KEY (BookingID)
    REFERENCES BOOKING(BookingID) ON DELETE CASCADE,
  INDEX idx_delivery_status (DeliveryStatus)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 13. REVIEW — one per booking, rating 1..5
-- ------------------------------------------------------------
CREATE TABLE REVIEW (
  ReviewID   INT AUTO_INCREMENT PRIMARY KEY,
  BookingID  INT NOT NULL UNIQUE,
  ClientID   INT NOT NULL,
  Rating     TINYINT NOT NULL,
  Comment    TEXT NULL,
  CreatedAt  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_review_booking FOREIGN KEY (BookingID)
    REFERENCES BOOKING(BookingID) ON DELETE CASCADE,
  CONSTRAINT fk_review_client FOREIGN KEY (ClientID)
    REFERENCES CLIENT(ClientID),
  CONSTRAINT chk_review_rating CHECK (Rating BETWEEN 1 AND 5),
  INDEX idx_review_client (ClientID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 14. NOTIFICATION — in-app only (no SMS/email claims)
-- ------------------------------------------------------------
CREATE TABLE NOTIFICATION (
  NotificationID INT AUTO_INCREMENT PRIMARY KEY,
  ClientID       INT NOT NULL,
  BookingID      INT NULL,
  Channel        VARCHAR(20) NOT NULL DEFAULT 'InApp',
  MessageBody    TEXT NOT NULL,
  DeliveryStatus VARCHAR(20) NOT NULL DEFAULT 'Sent',
  SentAt         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  IsRead         TINYINT(1) NOT NULL DEFAULT 0,
  CONSTRAINT fk_notif_client FOREIGN KEY (ClientID)
    REFERENCES CLIENT(ClientID) ON DELETE CASCADE,
  CONSTRAINT fk_notif_booking FOREIGN KEY (BookingID)
    REFERENCES BOOKING(BookingID) ON DELETE CASCADE,
  INDEX idx_notif_client (ClientID, IsRead),
  INDEX idx_notif_booking (BookingID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 15. AUDIT_LOG — control / feedback
-- ------------------------------------------------------------
CREATE TABLE AUDIT_LOG (
  LogID      INT AUTO_INCREMENT PRIMARY KEY,
  UserID     INT NULL,
  Action     VARCHAR(100) NOT NULL,
  TargetTable VARCHAR(100) NULL,
  RecordID   VARCHAR(50) NULL,
  CreatedAt  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_audit_user FOREIGN KEY (UserID)
    REFERENCES USER_ACCOUNT(UserID) ON DELETE SET NULL,
  INDEX idx_audit_created (CreatedAt),
  INDEX idx_audit_user (UserID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Settings (key-value) — currency etc.
-- ------------------------------------------------------------
CREATE TABLE SETTINGS (
  SettingKey   VARCHAR(100) PRIMARY KEY,
  SettingValue VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Sample data marker note:
-- All rows seeded by seed.sql are demo data labelled
-- «بيانات تجريبية» and can be edited/deleted from admin screens.
-- ------------------------------------------------------------
