CREATE TABLE IF NOT EXISTS financial_transactions (
    transaction_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    booking_id INT NOT NULL,
    transaction_type ENUM('Income', 'Expense') NOT NULL,
    category VARCHAR(60) NOT NULL,
    payment_method VARCHAR(40) NULL,
    amount DECIMAL(10, 2) NOT NULL,
    transaction_date DATE NOT NULL,
    description VARCHAR(500) NULL,
    created_by INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (transaction_id),
    INDEX financial_booking_date_idx (booking_id, transaction_date),
    INDEX financial_type_date_idx (transaction_type, transaction_date),
    INDEX financial_category_idx (category)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS trip_financial_settlements (
    booking_id INT NOT NULL,
    settled_by INT NOT NULL,
    settled_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    settlement_note VARCHAR(500) NULL,
    PRIMARY KEY (booking_id)
) ENGINE=InnoDB;
