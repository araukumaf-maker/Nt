# NTabhay.cc — Batches & Lecture Portal

Simple PHP web app for displaying course batches, overview details, time tables, nested subject/folder content (PDFs, tests, `.m3u8` HLS lectures, and direct YouTube links), live sessions, and an admin panel.

## Local Run (Termux / Linux)

```bash
./start.sh
```

- Site: `http://localhost:8080/`
- Admin: `http://localhost:8080/admin.php`
- Set custom admin password via `NTABHAY_ADMIN_PASSWORD` env var (defaults to `admin123` in `includes/config.php`).

## Docker / Cloud Deployment (Render, Koyeb, Railway)

This repository includes `Dockerfile` (`php:8.3-apache` with `mod_rewrite`, `AllowOverride All`, and `$PORT` support) and `render.yaml`.

### Push to GitHub

```bash
git config user.name "Your Name"
git config user.email "you@example.com"
git add -A
git commit -m "Initial NTabhay.cc PHP app with Dockerfile"

gh auth login
gh repo create ntabhay-batches --private --source=. --remote=origin --push
```

> **Security note:** Use a **private** repository or set the `NTABHAY_ADMIN_PASSWORD` environment variable on your cloud host so your admin password is not exposed.

### Deploy Free on Render / Koyeb
1. Connect your GitHub repo on [Render](https://render.com) or [Koyeb](https://www.koyeb.com) using the **Docker** runtime (`render.yaml` is included for Render).
2. Add environment variable `NTABHAY_ADMIN_PASSWORD` with your chosen password.
3. Optional: If you own a `.cc` domain (such as `ntabhay.cc`), add it under **Custom Domains** in your host dashboard and point your DNS record there.
