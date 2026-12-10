"""Seed production.db with 30 days of synthetic connector-assembly runs."""
import random, sqlite3, datetime as dt
random.seed(7)
LINES = {"Line A": ("CN-2041", 9.0), "Line B": ("CN-3310", 12.5), "Line C": ("HX-0880", 18.0)}
db = sqlite3.connect("production.db")
db.executescript(open("schema.sql").read())
db.execute("DELETE FROM runs")
start = dt.date.today() - dt.timedelta(days=30)
rows = []
for d in range(30):
    day = start + dt.timedelta(days=d)
    if day.weekday() == 6: continue
    for line, (part, ideal) in LINES.items():
        for shift in ("Day", "Swing", "Night"):
            run = 480
            down = int(random.gauss(45 if line != "Line C" else 70, 15)); down = max(5, min(down, 200))
            speed = random.uniform(0.80, 0.97)
            total = int((run - down) * 60 / ideal * speed)
            scrap = int(total * random.uniform(0.005, 0.04 if line != "Line B" else 0.07))
            planned = int(run * 60 / ideal * 0.82)
            rows.append((day.isoformat(), shift, line, part, planned, total - scrap, scrap, run, down, ideal))
rows[40] = rows[40][:5] + (rows[40][5] * 2,) + rows[40][6:]  # planted data-entry error for the validation check
db.executemany("INSERT INTO runs (run_date,shift,line,part_no,planned_units,good_units,scrap_units,run_minutes,downtime_minutes,ideal_cycle_sec) VALUES (?,?,?,?,?,?,?,?,?,?)", rows)
db.commit(); print(f"Seeded {len(rows)} runs")
