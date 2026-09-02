-- VAT, and the money-type corrections it forces
--
-- Two things, together because the first cannot ship without the second: a percentage of
-- a non-round base almost always lands on fils, so adding tax to a system that stores or
-- prints money imprecisely turns a latent rounding fault into a visible one on day one.
--
-- ── Tax model ───────────────────────────────────────────────────────────────
--
-- Taxability is per fee plan, not global. Education is commonly exempt in the Gulf while
-- transport, books and sundries are standard-rated, so one switch for the whole system
-- would either overcharge parents or under-report tax.
--
-- The rate is snapshotted onto each payment rather than read from settings at display
-- time. Bahrain moved from 5% to 10% in January 2022; a receipt issued before that must
-- still show 5% forever. A system that recomputes tax from current settings silently
-- rewrites its own history, which is the thing an audit is looking for.
--
-- Prices are treated as VAT-exclusive: the plan fee is the net amount and tax is added.

ALTER TABLE subscription
  ADD COLUMN is_taxable TINYINT(1) NOT NULL DEFAULT 0
    COMMENT 'Whether VAT applies to this plan. Tuition is often exempt where transport is not.'
    AFTER transport_fee,
  ADD COLUMN idStream INT NULL DEFAULT NULL
    COMMENT 'Restrict this plan to one curriculum stream. NULL = available to all.'
    AFTER is_taxable,
  ADD COLUMN grade_level SMALLINT NULL DEFAULT NULL
    COMMENT 'Restrict this plan to one year group. NULL = available to all.'
    AFTER idStream;

ALTER TABLE subscription
  ADD CONSTRAINT subscription_FK_stream FOREIGN KEY (idStream) REFERENCES streams (idStream);

-- The tax actually charged, frozen at the moment of payment.
ALTER TABLE payment
  ADD COLUMN net_amount DECIMAL(10,3) NULL DEFAULT NULL
    COMMENT 'Amount before tax. NULL on rows written before VAT existed.'
    AFTER amount,
  ADD COLUMN tax_rate DECIMAL(6,3) NOT NULL DEFAULT 0.000
    COMMENT 'Percentage applied, as at the payment date. Never re-read from settings.'
    AFTER net_amount,
  ADD COLUMN tax_amount DECIMAL(10,3) NOT NULL DEFAULT 0.000
    COMMENT 'Tax portion of amount. amount = net_amount + tax_amount.'
    AFTER tax_rate;

-- ── Money types ─────────────────────────────────────────────────────────────
--
-- BHD divides into 1000 fils, so money is DECIMAL(10,3) throughout. These columns were
-- DECIMAL(10,2), which cannot represent a price of 2.505, and one was FLOAT, which cannot
-- represent 24.305 at all: it stores 24.30500114429742 and the error compounds on every
-- sum. Widening is lossless — every existing value survives unchanged.

ALTER TABLE rs_receipts
  MODIFY COLUMN total_amount DECIMAL(10,3) NOT NULL DEFAULT 0.000;

ALTER TABLE books                MODIFY COLUMN price          DECIMAL(10,3) NOT NULL DEFAULT 0.000;
ALTER TABLE payment_books        MODIFY COLUMN price_per_unit DECIMAL(10,3) NOT NULL DEFAULT 0.000;
ALTER TABLE miscellaneous_fees   MODIFY COLUMN default_amount DECIMAL(10,3) NOT NULL DEFAULT 0.000;
ALTER TABLE admission_fees_config MODIFY COLUMN default_amount DECIMAL(10,3) NOT NULL DEFAULT 0.000;
ALTER TABLE admission_enquiries
  MODIFY COLUMN book_fee        DECIMAL(10,3) NULL DEFAULT NULL,
  MODIFY COLUMN first_month_fee DECIMAL(10,3) NULL DEFAULT NULL,
  MODIFY COLUMN admission_fee   DECIMAL(10,3) NULL DEFAULT NULL;

-- ── Dead column ─────────────────────────────────────────────────────────────
--
-- student_subscription.discount was never applied to any fee calculation — the code says
-- so in a comment — and two rows hold the value 2024, a year somebody typed into it.
-- Discounts are expressed by putting a student on a discounted plan instead.

ALTER TABLE student_subscription DROP COLUMN discount;

-- Default tax settings: switched off, so nothing changes until a school turns it on.
INSERT INTO school_settings (setting_key, setting_value) VALUES
  ('vat_enabled', '0'),
  ('vat_rate', '10.000'),
  ('vat_number', '')
ON DUPLICATE KEY UPDATE setting_key = setting_key;
