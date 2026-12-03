# AI Builds My Website

Turn whatever a business owner already has into a ready-to-publish website — built with **Laravel**, **MySQL**, and **Google Gemini** while enforcing one **Golden Rule**: **never invent facts; if unsure, ask the user.**

## Features

- **Any-Mix Business Intake**: Business name & city, Google Business listing URL, existing website URL, social media links, PDFs (menus/brochures), price lists (`CSV`, `TSV`, `XLSX`, `XLS`, `JSON`, `TXT`, `PDF`), and business photos.
- **Multi-Source Ingestion & Web Search**:
  - Reads uploaded PDFs (`smalot/pdfparser` + `pdftotext` fallback), spreadsheets/CSVs, and image metadata/vision.
  - Scrapes accessible websites & Schema.org JSON-LD + OpenGraph metadata.
  - Searches the web (DuckDuckGo HTML + OpenStreetMap Nominatim by default, or optional Serper / Google CSE keys).
- **Edge-Case Protection**:
  - **Several businesses with the same name**: Detects distinct candidate listings and pauses with a disambiguation card so the owner confirms which business is theirs.
  - **Sources that disagree**: Normalizes phones, emails, addresses, and hours across sources and creates side-by-side conflict clarifications with source citations.
  - **Social sites that block scraping**: Detects HTTP 401/403/429/999 and login/anti-bot walls (Instagram, Facebook, LinkedIn, X, Cloudflare), searches for public snippets, and asks the owner to paste their bio instead of hallucinating.
- **Fact-Grounded AI Website Studio**:
  - Generates sections strictly from verified MySQL facts (`FactAuditorService` strips unverified phone numbers/emails).
  - Edit any section inline, reorder/hide sections, customize theme colors/typography/slug/SEO, **Regenerate Section with AI** with custom instructions, preview Desktop/Mobile live, and **Publish** to `/site/{slug}`.
- **Full MySQL Persistence**: Stores `websites`, `website_sources`, `extracted_facts`, `clarifications`, `website_sections`, and `website_revisions`.

## Quick Start (Docker Compose)

1. Copy `.env.example` to `.env` and add your free Gemini API key (never commit `.env` or API keys to git):
   ```sh
   cp .env.example .env
   # Set GEMINI_API_KEY=... in .env
   ```
   *(You can also configure a temporary browser-session Gemini key directly in the Studio UI header.)*

2. Start Laravel + MySQL 8:
   ```sh
   docker compose up -d --build
   docker compose exec app php artisan key:generate
   docker compose exec app php artisan migrate
   docker compose exec app php artisan storage:link
   ```

3. Open `http://localhost:8080` in your browser.

4. Run the test suite:
   ```sh
   docker compose exec app php artisan test
   ```

## Deploy to Railway (`production` branch)

Use the `production` branch (keeping `main` for local development):

1. In Railway, create a **New Project -> Deploy from GitHub Repo** and select the **`production`** branch.
2. Add a **MySQL** database service to the same project.
3. Add a **Volume** to your app service mounted at `/var/www/html/storage/app/public` so uploaded photos, PDFs, and price lists persist across deploys.
4. Set these environment variables on the app service:
   - `APP_NAME="AI Builds My Website"`
   - `APP_ENV=production`
   - `APP_DEBUG=false`
   - `APP_KEY=` (generate locally with `php artisan key:generate --show`)
   - `APP_URL=https://<your-railway-domain>.up.railway.app`
   - `DB_CONNECTION=mysql`
   - `DB_HOST=${{MySQL.MYSQLHOST}}`
   - `DB_PORT=${{MySQL.MYSQLPORT}}`
   - `DB_DATABASE=${{MySQL.MYSQLDATABASE}}`
   - `DB_USERNAME=${{MySQL.MYSQLUSER}}`
   - `DB_PASSWORD=${{MySQL.MYSQLPASSWORD}}`
   - `SESSION_DRIVER=database`
   - `CACHE_STORE=database`
   - `GEMINI_API_KEY=` (your free Gemini key)
   - `GEMINI_MODEL=gemini-2.5-flash`
