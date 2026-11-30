<?php
$dbFile = __DIR__ . '/campus_assist.sqlite';

try {
    $pdo = new PDO("sqlite:" . $dbFile);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec("PRAGMA foreign_keys = ON");
    $pdo->exec("PRAGMA busy_timeout = 5000");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id TEXT UNIQUE NOT NULL,
            full_name TEXT NOT NULL,
            email TEXT UNIQUE NOT NULL,
            phone TEXT,
            password_hash TEXT NOT NULL,
            role TEXT DEFAULT 'student',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS login_attempts (
            ip_address TEXT PRIMARY KEY,
            attempts INTEGER DEFAULT 1,
            last_attempt DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS tickets (
            id TEXT PRIMARY KEY,
            student_id TEXT NOT NULL,
            subject TEXT NOT NULL,
            status TEXT DEFAULT 'Pending',
            messages TEXT DEFAULT '[]',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS applications (
            id TEXT PRIMARY KEY,
            student_id TEXT NOT NULL,
            college_name TEXT NOT NULL,
            status TEXT DEFAULT 'Shortlisted',
            notes TEXT DEFAULT '',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS documents (
            id TEXT PRIMARY KEY,
            student_id TEXT NOT NULL,
            doc_type TEXT NOT NULL,
            label TEXT NOT NULL,
            is_required INTEGER NOT NULL DEFAULT 1,
            status TEXT NOT NULL DEFAULT 'Pending',
            original_name TEXT,
            stored_name TEXT,
            mime_type TEXT,
            file_size INTEGER,
            advisor_remarks TEXT DEFAULT '',
            reviewed_by TEXT,
            uploaded_at DATETIME,
            reviewed_at DATETIME,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(student_id, doc_type)
        );
        CREATE INDEX IF NOT EXISTS idx_documents_student ON documents(student_id);
        CREATE INDEX IF NOT EXISTS idx_documents_status ON documents(status);

        CREATE TABLE IF NOT EXISTS colleges (
            id TEXT PRIMARY KEY,
            name TEXT NOT NULL,
            aliases TEXT DEFAULT '',
            city TEXT,
            area TEXT,
            type TEXT,
            lat REAL,
            lng REAL,
            website TEXT,
            summary TEXT,
            courses TEXT,
            accreditation TEXT,
            fees TEXT,
            hostel TEXT,
            cutoffs TEXT,
            placements TEXT,
            amenities TEXT,
            admission_process TEXT,
            data_year TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );
        CREATE INDEX IF NOT EXISTS idx_colleges_city ON colleges(city);
    ");

    // Seed default Department Admin
    if ((int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'advisor'")->fetchColumn() === 0) {
        $pdo->prepare("INSERT INTO users (user_id, full_name, email, phone, password_hash, role) VALUES (?, ?, ?, ?, ?, 'advisor')")
            ->execute(['usr-admin-01', 'Department Admin', 'admin@campusassist.in', '9876543210', password_hash('Admin@1234', PASSWORD_BCRYPT)]);
    }

    // Seed 15 verified Maharashtra colleges (Hardcoded dataset from web sources)
    if ((int)$pdo->query("SELECT COUNT(*) FROM colleges")->fetchColumn() === 0) {
        $colleges = [
            [
                'col-coep', 'COEP Technological University', 'coep, college of engineering pune, coep tech', 'Pune', 'Shivajinagar', 'Engineering',
                18.5293, 73.8567, 'https://www.coeptech.ac.in',
                'Autonomous state technological university established in 1854 on a 36-acre campus in Shivajinagar, Pune.',
                'B.Tech in Computer Engineering, IT, Robotics & AI, E&TC, Mechanical, Electrical, Civil, Metallurgy',
                'NAAC A+ | NIRF #90 (Engineering) | UGC Autonomous',
                '₹1,35,200/year (Open Category); SC/ST/EWS concessions as per MahaDBT',
                'On-campus hostels for boys & girls (~₹45,000/year including mess)',
                'MHT-CET GOPENS CAP Round 1: CSE 99.84–99.90%ile | IT 99.81%ile | E&TC 99.70%ile',
                'Average: ₹12.0 LPA | Highest: ₹87.0 LPA | Recruiters: D.E. Shaw, NVIDIA, Google, Microsoft, Amazon',
                '36-acre campus, boat club, smart classrooms, central library, innovation hub',
                '100% merit-based through State CET Cell Maharashtra CAP Rounds',
                '2025-26'
            ],
            [
                'col-vjti', 'Veermata Jijabai Technological Institute (VJTI)', 'vjti, vjti mumbai, matunga engineering', 'Mumbai', 'Matunga', 'Engineering',
                19.0222, 72.8561, 'https://vjti.ac.in',
                'Premier government-aided autonomous engineering institute in Mumbai established in 1887.',
                'B.Tech in Computer Engineering, IT, Electronics & Telecommunication, Electrical, Mechanical, Civil, Textile',
                'AICTE Approved | Autonomous (University of Mumbai) | NIRF #101-150',
                '₹85,000/year (Open Category); ~₹3.37L total 4-year tuition fee',
                'Limited on-campus hostel capacity (~₹35,000/year)',
                'MHT-CET GOPENS CAP Round 1: CSE 99.95–99.98%ile | IT 99.70–99.80%ile | E&TC 99.60%ile',
                'Average: ₹13.5 LPA | Highest: ₹57.0 LPA | Recruiters: Google, Microsoft, Amazon, J.P. Morgan, Barclays',
                'Historic Matunga campus, high-speed labs, central library, Technovanza fest',
                'Maharashtra State CET Cell CAP Rounds based on MHT-CET score',
                '2025-26'
            ],
            [
                'col-iitb', 'Indian Institute of Technology Bombay (IIT Bombay)', 'iit bombay, iitb, powai', 'Mumbai', 'Powai', 'Engineering',
                19.1334, 72.9133, 'https://www.iitb.ac.in',
                'Institute of National Importance ranked #3 in NIRF Engineering, located in Powai, Mumbai.',
                'B.Tech in CSE, Electrical, Mechanical, Aerospace, Chemical, Civil, Metallurgical, Engineering Physics',
                'NIRF #3 (Engineering) | Institute of National Importance',
                '~₹2,30,000/year; 100% tuition waiver for SC/ST/PwD & family income < ₹1 LPA',
                '18 residential hostels on campus (~₹35,000/semester including mess)',
                'JEE Advanced All India Rank: CSE Top ~65 AIR | Electrical Top ~450 AIR | Mechanical Top ~1,700 AIR',
                'Average: ₹21.8 LPA | Highest: ₹1+ Cr | Recruiters: Jane Street, Qualcomm, Google, Microsoft, Goldman Sachs',
                '550-acre green campus beside Powai Lake, Olympic-size pool, Tinkerers Lab',
                'JoSAA Counselling strictly via JEE Main + JEE Advanced rank',
                '2025-26'
            ],
            [
                'col-ict', 'Institute of Chemical Technology (ICT Mumbai)', 'ict, ict mumbai, udct', 'Mumbai', 'Matunga', 'Engineering & Pharmacy',
                19.0235, 72.8588, 'https://www.ictmumbai.edu.in',
                'Deemed-to-be University renowned globally for Chemical Engineering, Pharma, and Food Technology.',
                'B.Chem.Engg, B.Tech (Food, Pharma, Polymer, Dyestuff, Oils, Surface Coating), B.Pharm',
                'NAAC A++ | NIRF #41 (Engineering) & #11 (Pharmacy)',
                '₹85,000/year (~₹3.80L total B.Tech tuition)',
                '5 hostel blocks on Matunga campus (~₹38,000/year)',
                'MHT-CET GOPENS: Chemical Engineering 99.50–99.80%ile | Food Tech 99.00+%ile | B.Pharm 99.10+%ile',
                'Average: ₹9.0 LPA | Highest: ₹25.0+ LPA | Recruiters: Reliance Industries, BASF, Cipla, Asian Paints, Unilever',
                'Specialized pilot plants, analytical instrumentation labs, research faculty',
                'Maharashtra CET Cell CAP Rounds (MHT-CET / JEE Main / NEET)',
                '2025-26'
            ],
            [
                'col-spit', 'Sardar Patel Institute of Technology (SPIT)', 'spit, spit mumbai, andheri engineering', 'Mumbai', 'Andheri West', 'Engineering',
                19.1232, 72.8372, 'https://www.spit.ac.in',
                'Premier unaided autonomous engineering institute in Andheri West, Mumbai.',
                'B.Tech in Computer Engineering, CSE (AI & ML), CSE (Data Science), Electronics & Telecommunication',
                'NAAC A | Autonomous (University of Mumbai)',
                '₹1,98,000/year (~₹7.9L total 4-year fee)',
                'No on-campus hostel; PG/private student housing abundant in Andheri & Vile Parle',
                'MHT-CET GOPENS: CSE 99.42–99.75%ile | CSE AI/DS 99.30%ile | E&TC 99.10%ile',
                'Average: ₹15.14 LPA | Highest: ₹61.55 LPA | Recruiters: PhonePe, J.P. Morgan, Morgan Stanley, Microsoft, Barclays',
                '47-acre Bhavans campus, lakeside greenery, incubation center, coding clubs',
                'Maharashtra CET Cell CAP Rounds + Institute Level Quota',
                '2025-26'
            ],
            [
                'col-pict', 'SCTR Pune Institute of Computer Technology (PICT)', 'pict, pict pune, dhankawadi', 'Pune', 'Dhankawadi', 'Engineering',
                18.4575, 73.8508, 'https://pict.edu',
                'Top private autonomous institute in Pune dedicated exclusively to Computer, IT, and E&TC branches.',
                'B.E. in Computer Engineering, Information Technology, Electronics & Telecommunication, AI & Data Science',
                'NAAC A+ | Autonomous (SPPU Affiliated)',
                '₹1,05,000/year (~₹4.20L total 4-year tuition)',
                'Separate boys & girls hostels on campus (~₹95,000/year with mess)',
                'MHT-CET GOPENS: Computer Engineering 99.50–99.70%ile | IT 99.20–99.40%ile | E&TC 98.40–99.00%ile',
                'Average: ₹12.0 LPA | Highest: ₹48.0 LPA | Recruiters: PhonePe, Goldman Sachs, Deutsche Bank, Mastercard, Amazon',
                'Compact tech-focused campus, 24x7 computing labs, strong competitive coding culture',
                'Maharashtra CET Cell CAP Rounds (MHT-CET & JEE Main)',
                '2025-26'
            ],
            [
                'col-vit', 'Vishwakarma Institute of Technology (VIT Pune)', 'vit, vit pune, bibwewadi', 'Pune', 'Bibwewadi', 'Engineering',
                18.4636, 73.8682, 'https://www.vit.edu',
                'Autonomous private engineering institute in Pune known for flexible curriculum and strong IT placements.',
                'B.Tech in CSE, IT, AI & ML, Data Science, E&TC, Mechanical, Instrumentation, Chemical',
                'NAAC A++ | NIRF #101-150 | Autonomous (SPPU)',
                '₹1,92,000/year (~₹7.68L total tuition via MHT-CET CAP)',
                'Off-campus affiliated hostels (~₹1.10L/year)',
                'MHT-CET GOPENS: CSE 98.09–99.45%ile | IT 97.80%ile | AI/ML 97.50%ile | E&TC 96.20%ile',
                'Average: ₹9.5 – ₹11.5 LPA | Highest: ₹45.0 LPA | Recruiters: NVIDIA, Barclays, Ansys, Infosys, Accenture',
                '7.25-acre Wi-Fi campus, AR/VR & 3D printing labs, semester-long internships',
                'Maharashtra CET Cell CAP Rounds + 20% Institute Level Quota',
                '2025-26'
            ],
            [
                'col-pccoe', 'Pimpri Chinchwad College of Engineering (PCCOE)', 'pccoe, nigdi, pimpri chinchwad', 'Pune', 'Nigdi', 'Engineering',
                18.6517, 73.7616, 'https://www.pccoepune.com',
                'Leading autonomous private-aided engineering institute in Pune industrial belt.',
                'B.Tech in Computer Engineering, CSE (AI & ML), IT, E&TC, Mechanical, Civil',
                'NAAC A | NIRF #201-300 | Autonomous (SPPU)',
                '₹1,55,000/year (~₹6.03L total 4-year tuition)',
                'On-campus boys & girls hostels (~₹85,000/year)',
                'MHT-CET GOPENS: Computer Engineering 98.80–99.00%ile | IT 98.30%ile | E&TC 96.80%ile',
                'Average: ₹6.5 – ₹8.5 LPA | Highest: ₹32.0 LPA | Recruiters: PTC, KPIT, Dassault Systemes, Capgemini, TCS',
                '10-acre campus near Akurdi railway station, strong placement training cell',
                'Maharashtra CET Cell CAP Rounds (MHT-CET & JEE Main)',
                '2025-26'
            ],
            [
                'col-djsce', 'Dwarkadas J. Sanghvi College of Engineering (DJSCE)', 'dj sanghvi, djsce, vile parle', 'Mumbai', 'Vile Parle West', 'Engineering',
                19.1075, 72.8371, 'https://www.djsce.ac.in',
                'Autonomous private-aided engineering institute managed by SVKM in Vile Parle, Mumbai.',
                'B.Tech in Computer Engineering, IT, CSE (Data Science), AI & ML, AI & Data Science, E&TC, Mechanical',
                'NAAC A | Autonomous (University of Mumbai)',
                '₹2,20,000/year (~₹8.80L total 4-year fee)',
                'No college hostel; private student hostels/PGs in Vile Parle & Juhu',
                'MHT-CET GOPENS: Computer Engineering 98.80–99.20%ile | IT 98.50%ile | AI/DS 98.10%ile',
                'Average: ₹9.0 – ₹11.0 LPA | Highest: ₹42.0 LPA | Recruiters: J.P. Morgan, Morgan Stanley, Deloitte, Amazon, Oracle',
                'Modern air-conditioned urban campus, SAE racing teams, research labs',
                'Maharashtra CET Cell CAP Rounds (Open + Gujarati Minority + All India)',
                '2025-26'
            ],
            [
                'col-cummins', 'MKSSS Cummins College of Engineering for Women', 'cummins, cummins pune, karvenagar', 'Pune', 'Karvenagar', 'Engineering',
                18.4865, 73.8165, 'https://www.cumminscollege.org',
                'Premier autonomous women-only engineering college in Pune with top corporate placements.',
                'B.Tech in Computer Engineering, IT, Electronics & Telecommunication, Instrumentation, Mechanical',
                'NAAC A | Autonomous (SPPU)',
                '₹1,94,000/year (~₹7.78L total 4-year fee)',
                'On-campus girls hostels (~₹90,000/year)',
                'MHT-CET LOPENS (Ladies Open): Computer Engineering 98.40–98.90%ile | IT 98.00%ile | E&TC 96.50%ile',
                'Average: ₹11.5 LPA | Highest: ₹50.0 LPA | Recruiters: Microsoft, Salesforce, Goldman Sachs, Cisco, Citi',
                'Safe residential campus in Karvenagar, strong industry mentorship programs',
                'Maharashtra CET Cell CAP Rounds (Women-only admissions)',
                '2025-26'
            ],
            [
                'col-wce', 'Walchand College of Engineering (WCE Sangli)', 'walchand, wce sangli', 'Sangli', 'Vishrambag', 'Engineering',
                16.8457, 74.6015, 'https://www.walchandsangli.ac.in',
                'Historic government-aided autonomous engineering institute on a 90-acre campus in Sangli.',
                'B.Tech in CSE, IT, Electronics, Electrical, Mechanical, Civil',
                'NAAC A | Autonomous (Shivaji University)',
                '₹85,000/year (~₹3.40L total 4-year tuition)',
                'Large on-campus hostels (~₹32,000/year)',
                'MHT-CET GOPENS: CSE 99.20–99.40%ile | IT 98.90%ile | Electronics 97.80%ile',
                'Average: ₹9.5 LPA | Highest: ₹43.0 LPA | Recruiters: Amazon, Google, Rakuten, Deutsche Bank, Siemens',
                '90-acre lush campus, Ajit Gulabchand Central Library, high ROI fees',
                'Maharashtra CET Cell CAP Rounds',
                '2025-26'
            ],
            [
                'col-vnit', 'Visvesvaraya National Institute of Technology (VNIT Nagpur)', 'vnit, vnit nagpur', 'Nagpur', 'South Ambazari Road', 'Engineering',
                21.1232, 79.0515, 'https://vnit.ac.in',
                'Institute of National Importance and premier NIT in Vidarbha, Maharashtra.',
                'B.Tech in CSE, ECE, EEE, Mechanical, Chemical, Civil, Metallurgical, Mining; B.Arch',
                'NIRF #44 (Engineering) | Institute of National Importance',
                '₹1,25,000/year (~₹5.47L total tuition; fee waivers for SC/ST/low-income)',
                '11 hostels on 215-acre campus (~₹40,000/year)',
                'JEE Main CRL Rank (Home State Maharashtra): CSE ~5,500 AIR | ECE ~11,000 AIR | Mechanical ~22,000 AIR',
                'Average: ₹11.2 LPA | Highest: ₹64.0 LPA | Recruiters: Oracle, Goldman Sachs, Texas Instruments, Bajaj Auto',
                '215-acre green campus, sports complex, central library, Axis fest',
                'JoSAA / CSAB Counselling via JEE Main rank (50% Home State quota)',
                '2025-26'
            ],
            [
                'col-mitwpu', 'MIT World Peace University (MIT-WPU)', 'mit wpu, mit pune, kothrud', 'Pune', 'Kothrud', 'Engineering & Pharmacy',
                18.5177, 73.8151, 'https://mitwpu.edu.in',
                'State private university in Kothrud, Pune offering B.Tech, B.Pharm, Management, and Design.',
                'B.Tech (CSE, AI & DS, Cyber Security, ECE, Mechanical, Robotics), B.Pharm, BBA, B.Des',
                'NIRF #101-150 (Engineering) | UGC Approved State Private University',
                '₹3,25,000 – ₹3,75,000/year for B.Tech CSE; ₹2,35,000/year for B.Pharm',
                'Off-campus managed hostels (~₹1.30L/year)',
                'MHT-CET / JEE Main / PERA CET: B.Tech CSE 93–96+%ile | ECE 89–92%ile',
                'Average: ₹6.5 – ₹7.5 LPA | Highest: ₹51.36 LPA | Recruiters: IBM, Infosys, Cognizant, Barclays, Mercedes-Benz',
                '65-acre Kothrud campus, modern labs, peace studies programs',
                'University Merit Admission via JEE Main / MHT-CET / PERA CET scores',
                '2025-26'
            ],
            [
                'col-bjmc', 'B.J. Government Medical College (BJMC Pune)', 'bjmc, bj medical, sassoon', 'Pune', 'Station Road', 'Medical',
                18.5256, 73.8712, 'https://bjmcpune.org',
                'Premier government medical college in Pune attached to Sassoon General Hospital.',
                'MBBS (250 seats), MD/MS Postgraduate Courses, B.Sc Nursing',
                'NMC Approved | Affiliated to MUHS Nashik',
                '₹1,35,000/year (~₹6.1L total MBBS tuition; reserved category fee waivers)',
                'Government medical hostels on campus (~₹18,000/year)',
                'NEET-UG State Quota (Open): ~645+ Marks (AIR under 5,000) | OBC: ~625+ Marks',
                'Mandatory 1-year paid internship at Sassoon General Hospital (~₹18,000/month stipend)',
                'Attached to 1,300+ bed Sassoon General Hospital providing high clinical case exposure',
                'MCC (15% AIQ) & State CET Cell Maharashtra (85% State Quota) via NEET-UG',
                '2025-26'
            ],
            [
                'col-bvp-pharm', 'Bharati Vidyapeeth Poona College of Pharmacy', 'poona college of pharmacy, bvp pharmacy, erandwane', 'Pune', 'Erandwane', 'Pharmacy',
                18.5065, 73.8318, 'https://pcp.bharatividyapeeth.edu',
                'Top-ranked pharmacy institute in Pune offering B.Pharm, Pharm.D, and M.Pharm.',
                'B.Pharm (100 seats), Pharm.D (6 years), M.Pharm (Pharmaceutics, Pharmacology, Quality Assurance)',
                'NAAC A+ | NIRF #34-35 (Pharmacy) | PCI Approved',
                '₹1,65,000/year (~₹6.6L total B.Pharm fee)',
                'On-campus university hostels in Erandwane & Katraj (~₹85,000/year)',
                'MHT-CET (PCB/PCM) / BVP CET: 94–97+%ile for CAP seats',
                'Average: ₹4.1 LPA | Highest: ₹9.5 LPA | Recruiters: Cipla, Sun Pharma, Lupin, Cognizant Healthcare, IQVIA',
                'HPLC & analytical instrumentation labs, medicinal plant garden',
                'Maharashtra CET Cell Pharmacy CAP Rounds / BVP CET',
                '2025-26'
            ]
        ];

        $ins = $pdo->prepare("INSERT INTO colleges (id, name, aliases, city, area, type, lat, lng, website, summary, courses, accreditation, fees, hostel, cutoffs, placements, amenities, admission_process, data_year) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        foreach ($colleges as $c) {
            $ins->execute($c);
        }
    }
} catch (PDOException $e) {
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Database connection failed: ' . $e->getMessage()]);
    exit;
}
