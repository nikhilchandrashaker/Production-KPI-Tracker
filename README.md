# Production KPI Tracker

A PHP + SQLite web app for logging manufacturing runs and reporting production KPIs: OEE (availability × performance × quality), throughput, actual cycle time, scrap rate, and schedule attainment, by line and by day.

## Features
- **Run logging** with server-side validation (downtime ≤ run time, unit counts checked against line capacity at ideal cycle time)
- **KPI dashboard** with daily OEE trend and OEE-by-line charts (Chart.js)
- **Data discrepancy report** that flags records exceeding line capacity or 125% of plan (the sample data includes one planted entry error)
- **CSV export** of KPIs by line
- **Python data generator** producing 30 days of synthetic data for 3 connector-assembly lines × 3 shifts

## Run it
```bash
python generate_data.py     # creates production.db with sample data
php -S localhost:8000       # open http://localhost:8000
```
Requires PHP 8 with pdo_sqlite and Python 3.

## KPI definitions
| KPI | Formula |
|---|---|
| Availability | (run time − downtime) / run time |
| Performance | (total units × ideal cycle) / operating time |
| Quality | good units / total units |
| OEE | A × P × Q |
| Schedule attainment | good units / planned units |

## Stack
PHP 8, SQLite, SQL, Python, JavaScript (Chart.js), HTML/CSS
