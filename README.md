# berthiernicolas.fr

Tools for student pilots, built by a student pilot.

I'm training for my pilot licence at a flight school in Burgos, Spain. I was spending hours on navigation logs, doing the same calculations by hand before every cross-country flight, so I started building tools to do it for me. Almost all of the code was written with [Claude Code](https://claude.com/claude-code).

Live at **[berthiernicolas.fr](https://berthiernicolas.fr)**.

## What's inside

| Folder | What it does |
|---|---|
| `public_html/navlog/` | **Navlog Maker**: plans a VFR cross-country flight (headings, wind correction, times, fuel, mass & balance for the school's aircraft, NOTAM and TAF reading) and prints the school's navlog sheet as a PDF. |
| `public_html/sop/` | **SOP Trainer**: learn each aircraft's standard operating procedures, checked against the official manuals. |
| `public_html/QNH/` | **QNH**: the homepage, plus booking and coaching for ground-school sessions. |
| `public_html/calsiepa/` | Syncs the school's flight schedule into a calendar feed you can subscribe to. |
| `public_html/archive/` | Reference documents (airport briefings). |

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
