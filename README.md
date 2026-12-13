# OPT Student AI

Version 1.0.0

A WordPress plugin that gives each logged-in student a private OPT tracker on
one page: their own dates, jobs, changes to report, and a document checklist,
plus a fixed FAQ chat for common OPT questions.

**For tracking and learning only. This is not legal advice.** Rules and
individual situations vary, so always confirm anything important with your
DSO (your school's Designated School Official).

## Requirements

- WordPress 6.0 or newer
- PHP 7.4 or newer
- A MySQL (or MariaDB) database, which normal WordPress hosting already has

This needs real WordPress hosting with PHP and MySQL. **GitHub Pages cannot
run it** — GitHub Pages only serves static files, and this plugin needs PHP
and a database to save each user's data.

## Install

1. In your WordPress dashboard, go to **Plugins > Add New > Upload Plugin**.
2. Choose the `opt-student-ai.zip` file and click **Install Now**.
3. Click **Activate**. Activation creates the plugin's database tables.
4. Create a page (for example, "OPT Tracker") and put this shortcode in it:

   ```
   [opt_student_ai]
   ```

5. Publish the page.

### Users must log in

The tracker only works for logged-in users, so each student's dates stay
private to their own account. Logged-out visitors see a login link instead of
the tracker.

If students need to create their own accounts, you can turn on registration
under **Settings > General > Anyone can register** — but do this carefully:

- Set **New User Default Role** to **Subscriber**, never Administrator.
- Expect spam registrations on a public site, and consider a spam-protection
  or CAPTCHA plugin for the registration form.
- If only a known group will use it, it is safer to keep registration closed
  and create the accounts yourself under **Users > Add New**.

## Features

- **Your OPT profile** — program end date, OPT start and end dates, initial
  OPT or STEM OPT, and your travel signature date. Nothing is prefilled;
  every user starts blank and enters their own dates.
- **Jobs** — employer, title, start and end dates, and hours per week.
- **Unemployment estimate** — worked out from the dates and jobs you entered.
  See the limits below: it is an estimate, not the official count.
- **Changes to report** — record a started job, ended job, address change,
  employer change, or other change, with the date it happened, notes, and
  the date you reported it.
- **Document checklist** — 10 standard items (passport, visa, I-20, EAD,
  SSN, I-94, offer letter, pay stubs, travel signature, Form I-983) plus
  your own custom items.
- **FAQ chat** — answers to common OPT questions from a fixed set of
  questions and answers built into the plugin.
- **19 interface languages** — English, Hindi, Gujarati, Gujarati (Roman
  script), Telugu, Tamil, Marathi, Bengali, Punjabi, Urdu, Nepali, Chinese,
  Spanish, Portuguese, Korean, Japanese, Vietnamese, Arabic, and French.
  Your language choice is saved to your account.

## Data and privacy

- Data is **per user**. Every record is tied to a WordPress user ID, every
  request must come from a logged-in user with a valid security nonce, and
  every database query is limited to the current user's own rows. One student
  cannot read or change another student's data through the plugin.
- Data is stored in four tables in your own site's database (with your site's
  table prefix): `opt_sa_profiles`, `opt_sa_jobs`, `opt_sa_reports`, and
  `opt_sa_checklist`. The plugin backend makes no external API calls.
- As with any WordPress site, site administrators and whoever controls the
  hosting or database can technically access the database, so only host this
  somewhere you trust, keep WordPress updated, and use HTTPS.
- **Deactivating** the plugin keeps all data, so you can reactivate later.
- **Uninstalling** (deleting) the plugin drops all four tables and permanently
  deletes every user's tracker data. Back up your database first if you might
  want it back.

## Honest limits

- **It needs WordPress hosting with PHP and MySQL.** GitHub Pages and other
  static-only hosts cannot run it.
- **The chat is a fixed FAQ, not free-form AI.** It answers from a set of
  questions and answers written into the plugin. It does not understand new
  situations, read your documents, or know your case, and it can be out of
  date if rules change.
- **FAQ answers are in English.** The interface is translated into 19
  languages, but those translations are machine/human-unreviewed — they have
  not been checked by professional translators — and official terms (such as
  form names like I-20, I-94, and EAD) stay in English on purpose. If a
  translation and the English ever seem to disagree, trust the English and
  ask your DSO.
- **Tracking and learning only, not legal advice.** Nothing here replaces
  your DSO or an immigration attorney. Confirm deadlines, eligibility, and
  reporting duties with your DSO before you act.
- **The unemployment estimate may differ from SEVIS.** It is only as good as
  the dates and jobs you typed in, and SEVIS is the official record. If the
  two disagree, SEVIS and your DSO are what count.
- The plugin does not report anything to SEVIS, your school, or USCIS for
  you. Recording a change here is not the same as reporting it.

## Shortcode

```
[opt_student_ai]
```

There are no shortcode options in version 1.0.0. Put it on one page; the
tracker needs JavaScript turned on in the browser.
