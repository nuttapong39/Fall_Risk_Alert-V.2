-- เวอร์ชันที่ผู้ใช้แต่ละบัญชีสั่ง "ไม่ต้องแสดงอีกจนกว่าจะมีเวอร์ชันใหม่" บนการ์ด What's New
CREATE TABLE `whats_new_seen` (
  `user_id` INT NOT NULL,
  `version` VARCHAR(32) NOT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
