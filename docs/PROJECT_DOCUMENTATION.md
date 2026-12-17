# Student MS — Student Management System

**Product:** Student Management System (Student MS)
**Document:** Client Guide & Feature Overview
**Version:** 1.0
**Prepared:** December 2026

---

## Table of contents

1. [Project overview](#1-project-overview)
2. [Feature summary](#2-feature-summary)
3. [Demo access](#3-demo-access)
4. [Getting started](#4-getting-started)
5. [Dashboard](#5-dashboard)
6. [Students](#6-students)
7. [Courses](#7-courses)
8. [Enrollments](#8-enrollments)
9. [AI Assistant](#9-ai-assistant)
10. [How the data fits together](#10-how-the-data-fits-together)
11. [Glossary](#11-glossary)
12. [Security and audit](#12-security-and-audit)
13. [Technology summary](#13-technology-summary)
14. [Demo data](#14-demo-data)
15. [FAQ and troubleshooting](#15-faq-and-troubleshooting)
16. [Support and next steps](#16-support-and-next-steps)
17. [Appendix: quick-reference prompts](#17-appendix-quick-reference-prompts)

---

## 1. Project overview

**Student MS** is an administrative web application for running a university-style student records office. It gives staff a single place to manage **students**, **courses**, and **course enrollments**, and it adds an **AI Assistant** that can carry out routine data work from plain-language instructions.

The system is built around three ideas:

- **Everything lives in one admin panel.** Students, courses, and enrollments are connected, so looking up a student shows their courses, and a course shows how many students are enrolled.
- **The assistant is useful but never reckless.** It can read data instantly, but any change to the database is **staged for human approval** before it is saved.
- **Every change is traceable.** Conversations, the exact values to be written, who approved them, and the outcome are all recorded.

It is intended for front-office administrators and academic staff who need fast, reliable record-keeping without memorising forms or database queries.

---

## 2. Feature summary

| Area | What it gives you |
| --- | --- |
| **Dashboard** | Live counts, an enrollments-by-semester chart, the latest enrollments, and the current AI status. |
| **Students** | Full student records with search, filters, status tracking, auto-generated student codes, and soft delete/restore. |
| **Courses** | A course catalogue with instructors, credits, fees, and an "open for enrollment" switch. |
| **Enrollments** | Connect a student to a course for a term, then record grades, marks, and status. |
| **AI Assistant** | Add, find, update, and remove records using plain English. Reads run immediately; writes require approval. |
| **Audit trail** | A permanent record of every assistant-proposed change and its outcome. |

---

## 3. Demo access

| Item | Value |
| --- | --- |
| **Admin URL** | https://developer-beta.com/p7/test_ai/public/admin/login |
| **Email** | `admin@gmail.com` |
| **Password** | `password` |

The administrator signs in through this single page and is taken straight to the dashboard.

> **Security note:** These are demo credentials. Please change the password (and remove the credentials from this document) before sharing the system more widely or using it with real student data.

---

## 4. Getting started

1. Open the **Admin URL** above.
2. Enter the **email** and **password**, then click **Sign in**.
3. You will land on the **Dashboard**.

The left-hand sidebar is the main navigation. It lists **Students**, **Courses**, **Enrollments**, and, under an **Assistant** group, the **AI Assistant**. Each item shows a count badge so you can see the size of each area at a glance. The sidebar can be collapsed for more screen space, and the panel supports both light and dark modes.

---

## 5. Dashboard

The dashboard is the first screen after sign-in and gives an immediate picture of the system.

- **Overview statistics** — total students (and how many are currently active), graduated students (and any suspended), total courses (and how many are open for enrollment), total enrollments (in progress vs. completed), the average credits per enrollment, and how many assistant changes are **awaiting approval**.
- **Enrollments by semester** — a bar chart showing enrollment volume for each term (for example, "Autumn 2026").
- **Latest enrollments** — a table of the ten most recent enrollments, including student, course, term, status, and grade.
- **AI assistant status** — shows which language model provider is active (Gemini or the local Ollama fallback) and a link straight to the assistant.

Use the dashboard as a morning check-in and as a quick way to spot any assistant changes that still need a decision.

---

## 6. Students

The Students area is the core of the system.

### Student list
- Search by name, email, phone, or student code.
- Sort by code, name, status, or admission date.
- See each student's code, name, email, phone, gender, the courses they are enrolled in, status, and admission date.
- Filter by **status**, **gender**, **deleted only**, **no courses**, or use the **advanced** filter to combine student code, email, and status.

### Creating and editing a student
Student records are organised into clear sections:

| Section | Fields |
| --- | --- |
| **Identity** | Student code (auto-generated), first name, last name |
| **Contact** | Email, phone, guardian name, guardian phone |
| **Personal** | Date of birth, gender, address |
| **Enrolment** | Admission date, status |
| **Notes** | Free-text notes |

- **Student codes are generated automatically** in the `STU-0001` format, so they are always unique and consistent.
- Email addresses must be unique and valid.
- The code is locked after creation to protect references.

### Viewing a student
The view page shows a clean summary of the student, including contact details, guardian information, admission date, and a count of their enrollments. Email and phone can be copied with one click.

### Managing enrollments from a student
On a student's record, the **Enrollments** panel lets you add, edit, or remove that student's enrollments without leaving the page.

### Deleting and restoring
Students support **soft delete**: removing a student hides them from the normal list but keeps the record, so it can be **restored** later. A permanent **force delete** is also available for genuine cleanup and should be used with care.

---

## 7. Courses

The Courses area holds the catalogue of what can be taught.

### Course list
- Search by code or title; sort by code, title, credits, fee, or number of students.
- See each course's code, title (with instructor), credits, fee, enrolled-student count, and whether it is open for enrollment.
- Filter by **credits**, **open for enrollment**, **no students**, or **deleted only**.

### Course fields
| Field | Description |
| --- | --- |
| **Course code** | Short code such as `CS101` (letters and digits only). Must be unique. |
| **Title** | Name of the course. |
| **Description** | Optional summary of the course. |
| **Instructor** | The teacher responsible for the course. |
| **Credits** | Credit value (0–12). |
| **Fee** | Course fee (leave at 0 for no fee). |
| **Open for enrollment** | Switch that controls whether the course is offered. |

Courses support the same **soft delete, restore, and force delete** pattern as students.

---

## 8. Enrollments

An enrollment links **one student** to **one course** for **one term**. This is where grades and outcomes are recorded.

### Creating and editing an enrollment
- Choose the **student** (searchable by name, code, or email).
- Choose the **course**.
- Set the **semester** (Spring or Autumn) and **academic year**.
- Optionally set the **enrolled-on** date.
- Set the **status**: Enrolled, Completed, Dropped, or Failed.
- Record a **grade** and **marks** (0–100).

### Rules and safeguards
- A student cannot be enrolled in the same course **twice in the same semester**; the system prevents duplicates.
- Grades use the standard scale: **O, A+, A, B+, B, C, P, F**.
- Marks are validated to remain between 0 and 100.

### Enrollment list
- Search by student, code, course, semester, or year.
- Filter by **status**, **semester**, **academic year**, **course**, or **missing grade**.
- See student code and name, course code and title, term, year, status, grade, and marks.

---

## 9. AI Assistant

The AI Assistant lets staff describe what they want in everyday language. It is available under **Assistant → AI Assistant** in the sidebar.

### What it can do

**Read operations run immediately** — for example:

- "How many active students do we have?"
- "Show me all courses open for enrollment."
- "Find the student with code STU-0007."
- "Give me this semester's enrollment numbers."

**Write operations are staged for approval** — for example:

- "Add a student named Ada Lovelace, ada@uni.edu, phone 9876543210."
- "Enroll STU-0001 in CS101 for Autumn 2026."
- "Give John Doe an A in MA101."
- "Delete student STU-0007."

### The approval workflow

This is the heart of the system's safety model.

1. You ask in plain language.
2. If the request is a **read**, the assistant answers immediately.
3. If the request **changes data**, the assistant prepares a **change request card** showing the exact values that will be written.
4. Nothing is saved yet. You review the card and choose:
   - **Approve and apply** — the change is written using exactly the values shown.
   - **Reject** — nothing is written.
5. Destructive changes (deleting a student or an enrollment) are highlighted in red and clearly labelled, so they are never approved by accident.

The assistant always executes the **stored, approved values** — not a re-interpretation of the original sentence — so what you approve is exactly what gets saved.

### Audit trail

Every staged change is recorded with:

- the conversation and message it came from,
- the tool used and the exact arguments,
- the human-readable summary shown on the card,
- who resolved it and when,
- the final result (confirmed, rejected, or failed).

This gives a clear record of what the assistant proposed and what was actually applied.

### Safety rules the assistant follows

- It never invents student codes — the system generates them.
- It asks a short clarifying question rather than guessing missing or ambiguous details.
- If several students or courses match a name, it lists the candidates and asks which one is meant.
- It prefers changing a status over deleting a record.
- It treats deletes as permanent and warns accordingly.
- It keeps replies short and avoids repeating the confirmation prompt.

### Sessions

The assistant keeps a conversation history. **New session** starts a fresh conversation while preserving the previous transcript. If a change is still awaiting a decision, the assistant brings it back to your attention so an approval is never stranded.

### Model providers

The assistant uses **Google Gemini** by default and can fall back to a **local Ollama** model when no API key is configured. The active provider and model are shown at the top of the assistant page and on the dashboard, so it is always clear which model is answering.

---

## 10. How the data fits together

The system uses a simple, connected data model:

- A **Student** can have many **Enrollments**.
- A **Course** can have many **Enrollments**.
- An **Enrollment** belongs to exactly one Student and one Course, for a specific semester and academic year.
- Discussions with the assistant are stored as **Conversations** containing **Messages**.
- Each proposed change is stored as a **Pending Action**, linked to its conversation and resolved by an administrator.

In everyday terms: **students** enrol in **courses**, and each enrolment records the term and the outcome. The assistant's conversations and approvals sit alongside as an audit trail.

---

## 11. Glossary

| Term | Meaning |
| --- | --- |
| **Student code** | Unique identifier such as `STU-0001`, generated automatically. |
| **Student status** | Active, Inactive, Graduated, or Suspended. |
| **Gender** | Male, Female, Other, or Prefer not to say. |
| **Semester** | Spring or Autumn. |
| **Academic year** | The four-digit year of the term, e.g. 2026. |
| **Enrollment status** | Enrolled, Completed, Dropped, or Failed. |
| **Grade** | One of O, A+, A, B+, B, C, P, F. |
| **Marks** | Numeric score out of 100. |
| **Soft delete** | Hides a record but keeps it recoverable. |
| **Force delete** | Permanently removes a record; cannot be undone. |
| **Pending action** | An assistant-proposed change waiting for human approval. |

---

## 12. Security and audit

- **Login required.** The entire admin panel sits behind authentication; only signed-in administrators can access it.
- **Approval before write.** The assistant cannot change data on its own. Every write is a staged request that a person must approve.
- **Exact-value guarantee.** Approved actions run using the stored values shown on the card, so approval is precise.
- **Destructive actions are flagged.** Deletions are visually distinguished and labelled as destructive.
- **Auditable history.** Conversations, arguments, approvers, timestamps, and results are retained.
- **Recoverable deletes.** Students and courses use soft deletes (restorable) in the admin panel; only an explicit force delete or an approved assistant delete removes data permanently.
- **Credential hygiene.** Demo credentials in this document should be rotated before production use, and secrets such as database passwords and API keys are deliberately kept out of this guide.

---

## 13. Technology summary

For the client's technical stakeholders, Student MS is built on a modern, widely supported stack:

| Layer | Technology |
| --- | --- |
| **Language** | PHP 8.3 |
| **Framework** | Laravel 13 |
| **Admin panel** | Filament 5 |
| **Interactive UI** | Livewire 4 |
| **Database** | MySQL 8 |
| **Frontend styling** | Tailwind CSS with Vite |
| **AI provider** | Google Gemini, with local Ollama fallback |

This stack is actively maintained and makes the system straightforward to host, extend, and support. A full technical handover (setup, configuration, deployment, and testing) can be provided separately for the client's IT team.

---

## 14. Demo data

The system ships with realistic sample data so it can be explored immediately:

- **12 courses** across programming, databases, networks, mathematics, electronics, and related subjects.
- **40 students** with generated contact and personal details.
- **200 enrollments** spread across the current and previous academic years, with completed terms carrying grades and marks.

Sample data can be re-created at any time from the application's seeders. The live demo currently also contains a few records created during testing, so counts may be slightly higher.

---

## 15. FAQ and troubleshooting

**I can't sign in.**
Check that you are using the email and password in the [Demo access](#3-demo-access) section, and that the URL ends in `/admin/login`.

**The dashboard looks empty.**
The demo data may not have been imported. In a technical environment this is fixed by running the database seeder (see the technical handover).

**The assistant says the model is unavailable.**
The AI provider may not be configured, or the local fallback is offline. The dashboard's AI status widget shows the active provider; contact support if it stays unavailable.

**The assistant keeps asking me questions instead of acting.**
This is intentional. It asks for missing or ambiguous details rather than guessing, which protects your data.

**A change is waiting for approval — where is it?**
Open the **AI Assistant**; pending change cards are shown in the conversation, and the dashboard's "Awaiting approval" count also reflects them.

**Pages look unstyled.**
The frontend assets may need rebuilding in a technical environment; contact support or the IT team.

---

## 16. Support and next steps

- **Explore the demo** using the credentials in section 3.
- **Try the assistant** with the prompts in the appendix below.
- **Request changes** such as additional modules, reports, exports, multi-user roles, or branding.
- **Plan production readiness**: rotate demo passwords, configure the AI provider key, set up backups, and agree a hosting arrangement.

A separate technical handover document can cover installation, environment configuration, deployment, and automated tests for the client's engineering team.

---

## 17. Appendix: quick-reference prompts

| Goal | Example prompt | Type |
| --- | --- | --- |
| Add a student | "Add a student named Ada Lovelace, ada@uni.edu, phone 9876543210" | Write (approval) |
| Find a student | "Find student STU-0001" | Read |
| Update a student | "Change Ada Lovelace's status to graduated" | Write (approval) |
| Enrol a student | "Enroll STU-0001 in CS101 for Autumn 2026" | Write (approval) |
| Record a grade | "Give John Doe an A in MA101" | Write (approval) |
| Count students | "How many active students do we have?" | Read |
| List courses | "Show me all courses open for enrollment" | Read |
| Term statistics | "Give me this semester's enrollment numbers" | Read |
| Delete a student | "Delete student STU-0007" | Write (destructive, approval) |

> Reminder: read requests answer immediately; every write request waits for an administrator to approve it before anything is saved.

---

*End of document.*
