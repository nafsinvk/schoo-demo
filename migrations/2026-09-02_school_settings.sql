-- School-wide settings
--
-- Added for the school week. Which days are the weekend is not a property of a class —
-- it is a property of the school, and it differs by country: Friday and Saturday across
-- much of the Gulf, Saturday and Sunday in most of Europe, Thursday and Friday in a few
-- places still. It was hard-coded to Friday/Saturday in the teacher app, which quietly
-- made every other school wrong.
--
-- A key/value table rather than columns, because the next few settings are not knowable
-- yet and each one should not be a migration.

CREATE TABLE IF NOT EXISTS school_settings (
  setting_key   VARCHAR(64)  NOT NULL PRIMARY KEY,
  setting_value VARCHAR(255) NOT NULL,
  updated_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Day numbers follow the convention already used by classes.weekdays and
-- class_timetable.day_of_week: 1 = Monday through 7 = Sunday.
INSERT INTO school_settings (setting_key, setting_value)
VALUES ('weekend_days', '5,6')
ON DUPLICATE KEY UPDATE setting_key = setting_key;
