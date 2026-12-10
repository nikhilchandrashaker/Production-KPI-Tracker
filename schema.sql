CREATE TABLE IF NOT EXISTS runs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  run_date TEXT NOT NULL,
  shift TEXT NOT NULL CHECK (shift IN ('Day','Swing','Night')),
  line TEXT NOT NULL,
  part_no TEXT NOT NULL,
  planned_units INTEGER NOT NULL CHECK (planned_units > 0),
  good_units INTEGER NOT NULL CHECK (good_units >= 0),
  scrap_units INTEGER NOT NULL CHECK (scrap_units >= 0),
  run_minutes INTEGER NOT NULL CHECK (run_minutes > 0),
  downtime_minutes INTEGER NOT NULL CHECK (downtime_minutes >= 0),
  ideal_cycle_sec REAL NOT NULL CHECK (ideal_cycle_sec > 0),
  CHECK (downtime_minutes <= run_minutes)
);
