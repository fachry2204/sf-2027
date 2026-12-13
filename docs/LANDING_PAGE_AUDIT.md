# Landing page: audit and plan

Date: 2026-12-13. Status: built from mockup v2 (`docs/mockups/landing-page-v2.html`). "Latest releases" is left out until cover publishing is approved. Contacts: `LANDING_EMAIL`, `LANDING_WHATSAPP`, `LANDING_CITY` in `.env` (empty = hidden).

## Today
- `/` redirects to `/login` (`routes/web/public.php:18`). There is no landing page.
- Assets available: `public/images/logo-putih.webp`, `logo-oranges.webp`, `soundfresh-logo.webp`.

## Reference (dimensisuara.id, viewed at 1024px)
Dark navy, purple/magenta accent, font Manrope. Order:
1. Header: logo, Beranda / Layanan / Rilis / Kontak, Masuk, Daftar Gratis.
2. Hero: headline and two buttons on the left, dashboard illustration with 3 covers on the right, 3 short points.
3. Platform logo strip.
4. Services: 3 cards (distribution, publishing royalty, analytics).
5. Latest releases: 6 cover cards.
6. Call-to-action banner.
7. Contact: email, WhatsApp, location.
8. Footer with legal links.

## Plan
Same section order and layout, as SoundFresh:
- Colours `#ED3024` / `#FF9629`, SoundFresh logo, Plus Jakarta Sans + Inter, own Indonesian copy.
- Not copied: their logo, name, texts, cover images, illustration and contacts.
- One Blade view `resources/views/landing.blade.php` + `public/css/sf-landing.css`. No new dependency, no build.
- `/` shows the landing page to guests; signed-in users still go where they go today.
- Dashboard illustration is drawn in HTML/CSS and labelled as an example.
- Login, registration and all other pages stay unchanged.

## Needs the owner's answer
1. **Latest releases.** Covers are private files today. Showing them publicly needs a small public route limited to covers of published releases, and the artists' consent. Alternative: hide the section until then.
2. **Contacts:** email, WhatsApp number, city.
3. **Legal pages** (privacy, terms): none exist. Links are left out until the text is supplied.
4. If dimensisuara.id belongs to the owner and an identical copy is wanted, the original logo, images and texts must be supplied by the owner.

## Check after building
Desktop, tablet and 390px; keyboard focus; no horizontal overflow; `/login` still works.
