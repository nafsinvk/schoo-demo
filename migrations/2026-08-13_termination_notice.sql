-- Termination notice: the parent e-mail is drafted, reviewed and sent by hand.
--
-- Until now adminTerminate() sent the notice itself, inside the same request that closed
-- the subscriptions. The admin never saw what went out and could not stop it, so a
-- mistimed or mis-worded termination reached the parent before anyone could check it.
--
-- The termination and the notice are now separate steps. Terminating writes a draft row
-- here and sends nothing; the admin reads it, edits it if they want, and sends it — or
-- does not. The row keeps whatever was actually sent, so the file shows the wording the
-- parent received rather than a template it was generated from.
--
-- Safe to re-run.
--
-- RUN THE WHOLE FILE, in one session (mysql CLI, or the phpMyAdmin SQL tab). The
-- backfill at the bottom uses @variables, which do not survive if a control panel opens
-- a new connection per statement — it would then silently skip and leave the table short
-- of a column, which is exactly how message_html came to be missing on production after
-- an earlier version of this file had already created the table.
--
-- If your client rejects the PREPARE/EXECUTE block, run this single statement instead
-- (MariaDB, which production runs; on MySQL 8 drop the IF NOT EXISTS and ignore a
-- duplicate-column error):
--
--   ALTER TABLE `termination_notice`
--       ADD COLUMN IF NOT EXISTS `message_html` MEDIUMTEXT NULL AFTER `subject`;
--
-- Afterwards this must list message_html:
--
--   SELECT column_name FROM information_schema.columns
--    WHERE table_schema = DATABASE() AND table_name = 'termination_notice'
--    ORDER BY ordinal_position;

CREATE TABLE IF NOT EXISTS `termination_notice` (
    `id`              INT AUTO_INCREMENT PRIMARY KEY,
    `termination_id`  INT NOT NULL,
    `idStudent`       INT NOT NULL,

    -- Captured when the draft is built. The parent's address can change afterwards, and
    -- what matters on an audit is where this actually went.
    `recipient_email` VARCHAR(150) NULL,
    `recipient_name`  VARCHAR(150) NULL,

    `subject`         VARCHAR(255) NOT NULL,

    -- Just the paragraphs the admin wrote, kept apart from the assembled e-mail so the
    -- editor can offer plain rich text instead of a page of inline-styled markup.
    `message_html`    MEDIUMTEXT   NULL,

    -- The finished HTML that goes to the parent: message wrapped in the branded shell.
    `body`            MEDIUMTEXT   NOT NULL,

    -- draft: written, not sent. sent: delivered to the mail server.
    -- skipped: the admin decided this parent should not be e-mailed.
    -- failed: sending was attempted and the mailer refused it.
    `status`          ENUM('draft','sent','skipped','failed') NOT NULL DEFAULT 'draft',

    -- Set the first time the admin changes the wording, so a notice that went out
    -- verbatim can be told apart from one that was rewritten.
    `edited_at`       DATETIME NULL,
    `edited_by`       INT NULL,

    `sent_at`         DATETIME NULL,
    `sent_by`         INT NULL,
    `send_error`      VARCHAR(255) NULL,
    `skipped_reason`  VARCHAR(255) NULL,

    `created_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`      DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,

    -- One notice per termination: re-terminating is a new termination, not a second
    -- notice on the old one.
    UNIQUE KEY `uq_termination_notice` (`termination_id`),
    KEY `idx_notice_student` (`idStudent`),
    KEY `idx_notice_status` (`status`),

    CONSTRAINT `fk_notice_termination`
        FOREIGN KEY (`termination_id`) REFERENCES `termination_request` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Brings a table created by an earlier run of this file up to date. MySQL has no
-- ADD COLUMN IF NOT EXISTS, so the column is checked first and the ALTER is skipped
-- when it is already there — that keeps this file safe to re-run.
SET @needs_message_html := (
    SELECT COUNT(*) = 0
      FROM information_schema.columns
     WHERE table_schema = DATABASE()
       AND table_name   = 'termination_notice'
       AND column_name  = 'message_html'
);
SET @sql := IF(@needs_message_html,
    'ALTER TABLE `termination_notice` ADD COLUMN `message_html` MEDIUMTEXT NULL AFTER `subject`',
    'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
