CREATE DATABASE payroll_system;
USE payroll_system;

-- EMPLOYEES TABLE
CREATE TABLE employees (
    id INT PRIMARY KEY AUTO_INCREMENT,
    employee_id VARCHAR(50) UNIQUE NOT NULL,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    email VARCHAR(100),
    phone VARCHAR(20),
    position VARCHAR(100),
    department VARCHAR(100),
    basic_salary DECIMAL(10,2) NOT NULL,
    hourly_rate DECIMAL(10,2),
    hire_date DATE,
    status ENUM('Active', 'Inactive') DEFAULT 'Active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ATTENDANCE TABLE
CREATE TABLE attendance (
    id INT PRIMARY KEY AUTO_INCREMENT,
    employee_id VARCHAR(50),
    date DATE NOT NULL,
    time_in TIME,
    time_out TIME,
    hours_worked DECIMAL(5,2),
    overtime_hours DECIMAL(5,2) DEFAULT 0,
    status ENUM('Present', 'Absent', 'Late', 'Half-Day') DEFAULT 'Present',
    FOREIGN KEY (employee_id) REFERENCES employees(employee_id) ON DELETE CASCADE
);

-- DEDUCTIONS TABLE
CREATE TABLE deductions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    employee_id VARCHAR(50),
    sss DECIMAL(10,2) DEFAULT 0,
    philhealth DECIMAL(10,2) DEFAULT 0,
    pagibig DECIMAL(10,2) DEFAULT 0,
    tax DECIMAL(10,2) DEFAULT 0,
    other_deductions DECIMAL(10,2) DEFAULT 0,
    total_deductions DECIMAL(10,2) DEFAULT 0,
    FOREIGN KEY (employee_id) REFERENCES employees(employee_id) ON DELETE CASCADE
);

-- PAYROLL TABLE
CREATE TABLE payroll (
    id INT PRIMARY KEY AUTO_INCREMENT,
    employee_id VARCHAR(50),
    pay_period_start DATE NOT NULL,
    pay_period_end DATE NOT NULL,
    total_hours DECIMAL(10,2),
    overtime_hours DECIMAL(10,2),
    gross_pay DECIMAL(10,2),
    total_deductions DECIMAL(10,2),
    net_pay DECIMAL(10,2),
    payment_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    status ENUM('Pending', 'Paid') DEFAULT 'Pending',
    FOREIGN KEY (employee_id) REFERENCES employees(employee_id) ON DELETE CASCADE
);

-- PAYSLIPS TABLE
CREATE TABLE payslips (
    id INT PRIMARY KEY AUTO_INCREMENT,
    payroll_id INT,
    employee_id VARCHAR(50),
    payslip_number VARCHAR(50) UNIQUE,
    generated_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (payroll_id) REFERENCES payroll(id) ON DELETE CASCADE,
    FOREIGN KEY (employee_id) REFERENCES employees(employee_id) ON DELETE CASCADE
);

-- SAMPLE EMPLOYEE DATA
INSERT INTO employees (employee_id, first_name, last_name, email, position, department, basic_salary, hourly_rate, hire_date) VALUES
('EMP001', 'irene', 'Macala', 'irenemacala.com', 'Software Developer', 'IT', 30000, 178.57, '2023-01-15'),
('EMP002', 'Rina', 'Duhaylungsod', 'ireneduhaylungsod28@gmail.com', 'HR Manager', 'HR', 40000, 238.10, '2022-11-20');