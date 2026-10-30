# berthiernicolas.fr

Personal website of Nicolas Berthier, with the Navlog Maker and SOP Trainer tools.

## What goes online

Only the `public_html/` folder is uploaded to the web server. Everything else in this repository is source code, tooling or documentation and is not served.

- `public_html/` — the website (homepage, `navlog/`, `sop/`, `calsiepa/`, `admin/`, `archive/`).
- `Navlog maker/` — source of the Navlog Maker app, its tests and the deploy/build scripts (`tools/deploy.php`, `tools/build_showcase.php`). Not served.

## Sales demo (temporary)

`public_html/flyby/` is a sales demo built from `Navlog maker/` by `tools/build_showcase.php`. It uses fake data, has an open admin and no login. It is online, so delete it from the server after the FlyBy presentation, and do not deploy it again afterwards. `tools/deploy.php` does not touch this folder.

## Notes

- This repository is private on GitHub, but everyone with access to it (collaborators, anyone you add) can see everything committed here, including what is not uploaded.
- Do not commit secrets (passwords, API keys, `.env` files). Keep them on the server only.
