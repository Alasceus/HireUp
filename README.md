# HireUp

HireUp is a job board for young job seekers in Indonesia that supports **SDG 8: Decent Work and Economic Growth**. Every job comes from a company verified by an admin, every job shows its salary range, and every company shows its response rate: the share of applicants it answers within 14 days.

Built with plain PHP (no framework), MySQLi with prepared statements, HTML, CSS and a small amount of JavaScript.

## Requirements

**XAMPP 8.2.12** (PHP 8.2.12, MariaDB 10.4.32, Apache 2.4.58).

## Setup

The steps below assume XAMPP is installed in `C:\xampp`.

### 1. Get the code

Choose one of the two options.

**Option A: with Git**

1. Open the folder `C:\xampp\htdocs` in Visual Studio Code (File, Open Folder).
2. Open a terminal (Terminal, New Terminal) and run:

   ```
   git clone https://github.com/Alasceus/HireUp.git
   ```

3. Git creates the folder `C:\xampp\htdocs\HireUp` with the code inside it.

Run the command inside `htdocs` itself. Do not create an empty `HireUp` folder first: cloning inside it would create `htdocs\HireUp\HireUp`, and the address in step 4 would not work. If you already have an empty `HireUp` folder, run the command inside it with a dot at the end instead: `git clone https://github.com/Alasceus/HireUp.git .`

**Option B: without Git**

1. On the repository page, click **Code**, then **Download ZIP**.
2. Extract the ZIP into `C:\xampp\htdocs`.
3. Rename the extracted folder from `HireUp-main` to `HireUp`.

Either way, the file `C:\xampp\htdocs\HireUp\index.php` must exist.

### 2. Start the server

1. Open the **XAMPP Control Panel**.
2. Click **Start** next to **Apache**.
3. Click **Start** next to **MySQL**.

Both modules should turn green.

### 3. Import the database

1. Open `http://localhost/phpmyadmin` in the browser.
2. Click the **Import** tab at the top.
3. Under "File to import", click **Choose File** and select `C:\xampp\htdocs\HireUp\database\hireup.sql`.
4. Scroll down and click **Import** (labelled **Go** in some versions).

The file creates a database named `hireup` with all tables and the sample data. There is no need to create or select a database first.

### 4. Open HireUp

Open `http://localhost/HireUp/` in the browser.

## Test accounts

Every sample account uses the same password: `HireUp123!` (test data only).

| Role | Name | Email | What it shows |
| --- | --- | --- | --- |
| Admin | Admin HireUp | `admin@hireup.test` | Company verification, job reports, users, categories and the SDG Impact dashboard |
| Company HR, owner | Rina Wijaya | `rina@sinardata.test` | A verified company that answers its applicants, with applicants waiting |
| Company HR, member | Bayu Pratama | `bayu@sinardata.test` | An HR member who joined the same company with its join code |
| Company HR, owner | Hendra Gunawan | `hendra@majulogistik.test` | A verified company that never answers (0% response rate) |
| Company HR, owner | Robert Hamdani | `robert@jayasentosa.test` | A company with a job reported for "Asks for money" |
| Company HR, owner | Dewi Anggraini | `dewi@cahayakreatif.test` | A company that is not verified yet, so its jobs are hidden |
| Job seeker | Andi Saputra | `andi@mail.test` | A fresh graduate with a full profile and applications at every status |
| Job seeker | Sari Melati | `sari@mail.test` | An experienced seeker with uploaded certificates |
| Job seeker | Kevin Halim | `kevin@mail.test` | A brand-new account with empty pages |

New accounts can also be created on the Register page, as a job seeker or as company HR.

## Notes

- **Importing again resets everything.** `hireup.sql` deletes an existing `hireup` database before creating it again, so accounts and changes made while testing are lost.
- **Import shortly before a demo.** Sample dates are set relative to the moment of import, and response rates are counted from today's date. After some days the figures drift, and importing again brings them back.
- **Database login.** `includes/db.php` connects to `127.0.0.1` as `root` with no password, which is the XAMPP default. If your MySQL `root` user has a password, enter it in that file.
- **Port in use.** If Apache or MySQL does not start, another program may be using port 80 or 3306. Close that program, then start the module again.

## Folder structure

```
HireUp/
  index.php, jobs.php, job.php, ...   pages, one file per page
  assets/css/style.css                the stylesheet
  assets/js/main.js                   phone menu and delete confirmations
  includes/                           database connection, session, helpers, header, footer, access guards
  views/                              reusable page parts: job card, search bar, dashboards
  uploads/certificates/               uploaded certificate files
  database/hireup.sql                 tables and sample data
```
