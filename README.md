# CampusAssist — Maharashtra Admissions & Support Portal

## Architecture & Highlights
- **Zero External APIs:** Runs 100% locally on XAMPP (Apache + PHP + SQLite) with no API keys required.
- **No Chatbot System:** Replaced with a structured **Admissions Q&A Suggestion Portal** (curated question suggestions + instant hardcoded answers) and a **Verified Maharashtra Institutes Directory** (15 top colleges pre-seeded in `backend/db.php`).
- **Core Modules:**
  1. **Admissions Q&A & College Directory** (Category-filtered suggested questions, full institute cutoff/fee/placement cards, and PDF export)
  2. **Side-by-Side College Comparison** (Compare any two Maharashtra institutes directly from the hardcoded SQLite database)
  3. **CAP Document Verification Vault** (Student file upload + Department Admin review/approval workflow)
  4. **Interactive Maharashtra Campus Map** (Leaflet pins + GPS routing)
  5. **CAP Round Application Kanban Tracker & Live Helpdesk Tickets**

## Setup (XAMPP)
1. Extract `campus_ai` into `C:\xampp\htdocs\campus_ai`.
2. Start **Apache** in **XAMPP Control Panel**.
3. Open `http://localhost/campus_ai/index.html` in Chrome.

## Credentials
- **Department Admin:** `admin@campusassist.in` / `Admin@1234`
- **Student:** Register any new account via *Create Student Account*
