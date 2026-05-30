-- CourierBid Marketplace (CBM) - refund preparation schema
-- Additive only. Token: %%WP_PREFIX%%

CREATE TABLE %%WP_PREFIX%%cbm_refunds (
	id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
	job_id BIGINT(20) UNSIGNED NOT NULL,
	payment_id BIGINT(20) UNSIGNED NOT NULL,
	dispute_id BIGINT(20) UNSIGNED NULL DEFAULT NULL,
	customer_id BIGINT(20) UNSIGNED NOT NULL,
	courier_id BIGINT(20) UNSIGNED NULL DEFAULT NULL,
	stripe_refund_id VARCHAR(255) NULL DEFAULT NULL,
	idempotency_key VARCHAR(255) NULL DEFAULT NULL,
	amount DECIMAL(10,2) NOT NULL,
	amount_pence BIGINT(20) UNSIGNED NOT NULL,
	currency VARCHAR(10) NOT NULL DEFAULT 'GBP',
	status VARCHAR(50) NOT NULL DEFAULT 'refund_required',
	reason TEXT NULL DEFAULT NULL,
	processed_at DATETIME NULL DEFAULT NULL,
	failure_reason TEXT NULL DEFAULT NULL,
	created_by BIGINT(20) UNSIGNED NULL DEFAULT NULL,
	created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
	updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
	PRIMARY KEY (id),
	KEY job_id (job_id),
	KEY payment_id (payment_id),
	KEY dispute_id (dispute_id),
	KEY customer_id (customer_id),
	KEY courier_id (courier_id),
	KEY status (status),
	KEY stripe_refund_id (stripe_refund_id),
	KEY idempotency_key (idempotency_key)
) DEFAULT CHARACTER SET utf8mb4;
