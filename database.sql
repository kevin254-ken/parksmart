




CREATE DATABASE IF NOT EXISTS parking_system CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE parking_system;




CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    role ENUM('admin', 'operator') DEFAULT 'operator',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);




CREATE TABLE IF NOT EXISTS parking_slots (
    id INT AUTO_INCREMENT PRIMARY KEY,
    slot_number VARCHAR(10) NOT NULL UNIQUE,
    slot_type ENUM('car', 'motorcycle', 'truck') DEFAULT 'car',
    status ENUM('available', 'occupied', 'maintenance') DEFAULT 'available',
    floor VARCHAR(10) DEFAULT 'G',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);




CREATE TABLE IF NOT EXISTS vehicles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    plate_number VARCHAR(20) NOT NULL,
    vehicle_type ENUM('car', 'motorcycle', 'truck') DEFAULT 'car',
    owner_name VARCHAR(100),
    owner_phone VARCHAR(20),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_plate (plate_number)
);





CREATE TABLE IF NOT EXISTS tickets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_number VARCHAR(30) NOT NULL UNIQUE,
    qr_code VARCHAR(64) NOT NULL UNIQUE,
    slot_id INT NOT NULL,
    vehicle_id INT NOT NULL,
    issued_by INT NOT NULL,
    check_in TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    check_out TIMESTAMP NULL,
    duration_minutes INT DEFAULT 0,
    rate_per_hour DECIMAL(10,2) DEFAULT 100.00,
    total_amount DECIMAL(10,2) DEFAULT 0.00,
    status ENUM('active', 'completed', 'cancelled') DEFAULT 'active',
    payment_status ENUM('unpaid', 'paid') DEFAULT 'unpaid',
    payment_method ENUM('cash', 'mpesa', 'card') NULL,
    notes TEXT,
    FOREIGN KEY (slot_id) REFERENCES parking_slots(id),
    FOREIGN KEY (vehicle_id) REFERENCES vehicles(id),
    FOREIGN KEY (issued_by) REFERENCES users(id),
    INDEX idx_qr (qr_code),
    INDEX idx_status (status)
);




CREATE TABLE IF NOT EXISTS rates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    vehicle_type ENUM('car', 'motorcycle', 'truck') NOT NULL UNIQUE,
    rate_per_hour DECIMAL(10,2) NOT NULL,
    minimum_charge DECIMAL(10,2) DEFAULT 0.00,
    grace_period_minutes INT DEFAULT 15,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);




CREATE TABLE IF NOT EXISTS activity_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    action VARCHAR(100),
    details TEXT,
    ip_address VARCHAR(45),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);






INSERT INTO users (username, password, full_name, role) VALUES
('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'System Administrator', 'admin'),
('operator1', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Parking Operator', 'operator');


INSERT INTO parking_slots (slot_number, slot_type, floor) VALUES
('G-01','car','G'),('G-02','car','G'),('G-03','car','G'),('G-04','car','G'),('G-05','car','G'),
('G-06','car','G'),('G-07','car','G'),('G-08','car','G'),('G-09','car','G'),('G-10','car','G'),
('G-M1','motorcycle','G'),('G-M2','motorcycle','G'),('G-M3','motorcycle','G'),('G-M4','motorcycle','G'),
('G-T1','truck','G'),('G-T2','truck','G'),
('F1-01','car','F1'),('F1-02','car','F1'),('F1-03','car','F1'),('F1-04','car','F1'),
('F1-05','car','F1'),('F1-06','car','F1'),('F1-07','car','F1'),('F1-08','car','F1');


INSERT INTO rates (vehicle_type, rate_per_hour, minimum_charge, grace_period_minutes) VALUES
('car', 100.00, 50.00, 15),
('motorcycle', 50.00, 30.00, 15),
('truck', 200.00, 100.00, 15);
