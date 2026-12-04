ALTER TABLE financial_transactions
    ADD COLUMN voided_at TIMESTAMP NULL DEFAULT NULL,
    ADD COLUMN voided_by INT NULL,
    ADD COLUMN void_reason VARCHAR(500) NULL,
    ADD INDEX financial_voided_idx (voided_at);
