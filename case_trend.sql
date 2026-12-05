-- ยอดนับรายวันของกราฟแนวโน้ม (Case Trend) บนหน้าคิว — เก็บเฉพาะจำนวน ไม่มีข้อมูลผู้ป่วย
-- ลบทั้งตารางได้ ระบบจะนับจาก HOSxP ใหม่เอง (ดู docs/adr/0006)
CREATE TABLE IF NOT EXISTS `case_trend_cache` (
  `module`     VARCHAR(32) NOT NULL,
  `ym`         CHAR(7)     NOT NULL,
  `cond_hash`  CHAR(40)    NOT NULL,
  `days`       TEXT        NOT NULL,
  `counted_at` DATETIME    NOT NULL,
  PRIMARY KEY (`module`, `ym`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
