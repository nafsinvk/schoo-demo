-- Taxability for miscellaneous fees.
--
-- The per-plan flag added in 2026-09-03_vat_and_money_types.sql covered subscriptions
-- only, but the charges most likely to be standard-rated in the Gulf — transport, books,
-- uniforms — are raised as miscellaneous fees, not subscriptions. Without this column
-- those charges could never be taxed, and the VAT switch would silently under-report.
--
-- Defaults to 0: turning VAT on must not retroactively make anything taxable that an
-- admin has not deliberately marked.

ALTER TABLE miscellaneous_fees
  ADD COLUMN is_taxable TINYINT(1) NOT NULL DEFAULT 0
    COMMENT 'Whether this charge attracts VAT when VAT is enabled'
    AFTER default_amount;
