ALTER TABLE order_reception_details
    ADD COLUMN discount_per_box DECIMAL(10,2) DEFAULT 0 AFTER payment;

ALTER TABLE shipments
    ADD COLUMN discount_per_box DECIMAL(10,2) DEFAULT 0 AFTER payment;
