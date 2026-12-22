# CrimeWatch – Crime Reporting and Management System

CrimeWatch is a web-based crime reporting and management system developed to provide a platform where citizens can report incidents and administrators can receive, review, manage and track submitted reports.

The project aims to make crime reporting more organized by providing a centralized reporting system with evidence attachments, report status tracking and administrative notifications.

## Features

### Citizen Features
- User registration and login.
- Secure citizen accounts.
- Submit crime and incident reports.
- Provide incident descriptions, dates, times and locations.
- Attach supporting evidence to reports.
- Track submitted reports and their statuses.
- View personal account information.

### Administrator Features
- Administrative login and dashboard.
- View incoming crime reports.
- Receive in-app notifications when new reports are submitted.
- Review individual reports and their attached evidence.
- Update report statuses.
- Assign reports to an emergency service category:
  - Police
  - Fire Brigade
  - Ambulance
- View and manage submitted reports.

### Evidence Management
- Upload supporting photographs and PDF documents.
- Validate uploaded file types and sizes.
- Store evidence files separately from their database records.
- Provide controlled access to uploaded evidence.

## Technologies Used

| Technology | Purpose |
|---|---|
| HTML5 | Website structure |
| CSS3 | Styling and responsive layouts |
| JavaScript | Client-side functionality |
| PHP | Server-side development |
| MySQL | Database management |
| PDO | Database connectivity |
| XAMPP | Local development environment |
| Git and GitHub | Version control and project hosting |

## Project Structure

The project contains the following main files:

```text
crimewatch/
│
├── index.php
├── about.html
├── how-it-works.html
├── emergency-services.html
├── contact.html
│
├── login.php
├── register.php
├── logout.php
├── profile.php
│
├── report-crime.php
├── notifications.php
│
├── admin-dashboard.php
├── admin-report-details.php
│
├── db.example.php
├── db.php
├── .gitignore
└── README.md
```

Additional folders are used for supporting resources and uploaded evidence.

## Installation and Setup

### 1. Install the Requirements

Install XAMPP, which provides:
- Apache
- MySQL
- PHP
- phpMyAdmin

### 2. Clone the Repository

Open your terminal and run:

```bash
git clone https://github.com/peris-art/crimewatch.git
```

### 3. Move the Project

Place the cloned `crimewatch` folder inside your XAMPP `htdocs` directory.

For example:

```text
C:\xampp\htdocs\crimewatch
```

### 4. Configure the Database

Start Apache and MySQL from the XAMPP Control Panel.

Open phpMyAdmin and create a database named:

```text
crimewatch_db
```

Configure the database connection using the supplied example configuration.

Create a copy of `db.example.php` and name it:

```text
db.php
```

Update the database credentials in `db.php` if your local MySQL configuration is different.

**Important:** The actual database configuration file is excluded from GitHub for security reasons.

### 5. Set Up the Database Tables

Import the CrimeWatch database schema into `crimewatch_db`. The database must contain the tables required by the application, including users, reports, notifications and evidence.

### 6. Run the Application

Open your browser and visit:

```text
http://localhost/crimewatch/
```

## Security Considerations

CrimeWatch incorporates several security measures, including:
- Password hashing.
- Session-based authentication.
- Role-based access control.
- CSRF protection on supported forms.
- Prepared SQL statements using PDO.
- Server-side validation of uploaded evidence.
- Restricted access to uploaded evidence.

Database credentials and uploaded evidence are excluded from the public Git repository.

## Project Status

CrimeWatch is an ongoing development project. Features are being implemented and tested incrementally.

The current implementation is intended as a local development and demonstration prototype.

**Emergency Service Disclaimer:** Assigning a report to Police, Fire Brigade or Ambulance is an administrative categorization within the application. It does not dispatch real emergency personnel or contact actual emergency services.

## Future Improvements

Potential future enhancements include:
- Email and SMS notifications.
- Improved report analytics.
- Interactive incident mapping.
- Additional administrative reporting tools.
- Further security and usability improvements.

## Author

**Peris Njoroge**

GitHub: [peris-art](https://github.com/peris-art)

Project Repository: [CrimeWatch](https://github.com/peris-art/crimewatch)
