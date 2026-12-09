# berthiernicolas.fr

Tools for student pilots, built by a student pilot.

I'm training for my pilot licence at a flight school in Burgos, Spain. I was spending hours on navigation logs, doing the same calculations by hand before every cross-country flight, so I started building tools to do it for me. Almost all of the code was written with [Claude Code](https://claude.com/claude-code).

Live at **[berthiernicolas.fr](https://berthiernicolas.fr)**.

## Navlog Maker (`public_html/navlog/`)

Your VFR navlog, ready to fly. Click your route on the map, fill in the flight, and download your navlogs and mass & balance sheets.

What it does for a student:
- **Builds the navlog for you**: headings, wind correction, leg times and fuel, worked out from your route and the forecast winds.
- **Suggests a cruising altitude** that follows the semicircular rule for your direction of flight.
- **Checks mass & balance** for each aircraft in the school's fleet (Tecnam P2002, P2006, P2008, P-Mentor, PS-28 Cruiser, Piper PA-28): fuel is set to the maximum under MTOW, and the landing condition is checked.
- **Adds the latest TAF** to the M&B sheets when you download them on the day of the flight, and records the NOTAM bulletin number.
- **Prints the school's own forms** as PDFs, outbound and inbound, signed with your name and ready to send to your instructor.
- **Keeps your flights** in "My flights", so you can prepare the navlog the day before and finish the M&B sheets on the day.

Hours of manual planning become a few minutes, with fewer arithmetic mistakes.

## SOP Trainer (`public_html/sop/`)

Learn the Burgos standard operating procedures, then test yourself.
- **Study chapters**: the airport, the fleet, departures and arrivals, radio calls, emergencies and the school rules, with the maps redrawn.
- **Practice by topic**, with shuffled questions.
- **Exam mode**: 40 graded questions, like the exam in class.
- **Glossary** of the terms used, and **progress tracking** (chapters read, answers, mock exams).

Content is checked against the school's SOP and each aircraft's own SOP.

## QNH Formation (`public_html/QNH/`)

The site's homepage: one-to-one **ATPL and PPL theory tutoring** over video call, by a student pilot who passed all 13 ATPL theory exams.
- **Free setup call** to see where you are, which subjects to work on first, and your exam dates.
- **Live calendar** of free slots: book a 1 h or 2 h session in any ATPL or PPL subject.
- **Pay by card** through Stripe, per hour or with cheaper hour packs. Cancel for free up to a set time before a session.
- **Try a question**: pick a subject on the homepage and get an exam-style question with the explanation.
- **Student account** with your sessions, pack hours and receipts, email reminders before each session, and a message thread with your tutor.

## How it's built

Plain PHP, no framework and no build step. The whole site is the `public_html/` folder, uploaded as-is to a standard PHP host.

## Not in this repo

- Passwords, API keys and other config live only on the server (see `.gitignore`).
- Admin pages and personal data stay out of git.
- The Navlog Maker development sources, drafts and reference PDFs are kept locally.

## Safety note

These tools help with flight preparation. They do not replace official sources, your instructor, or your own checks. Always verify a navlog before you fly.

## License

MIT, see [LICENSE](LICENSE). Third-party libraries in `vendor/` folders (such as Dompdf) keep their own licenses.

## Also by me

French translation of [Questie](https://github.com/Questie/Questie), the quest-helper addon for World of Warcraft Classic.
