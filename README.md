# MG Multilang

A multilingual plugin for WordPress, written from scratch by MGraphics (GPL-2.0-or-later).
It covers what Polylang and Polylang Pro do for a directory-based site: languages,
translated posts, pages and terms, language URLs, a switcher, browser detection, hreflang,
per-language sitemaps, string translation, duplicate and sync, translated slugs, media
translation, DeepL, XLIFF, Yoast and Rank Math integration, a REST API and WP-CLI.

The first site is **hbgo.app**: Polish by default with no prefix, plus `/en/` and `/de/`.

- WordPress 6.6 or newer (tested on 7.2), PHP 7.4 or newer (tested on 8.5).
- Admin UI in English and Polish (`languages/`), translatable like any plugin.
- No PHP serialization anywhere: settings are JSON, translation groups live in their own table.
- WooCommerce support is planned for a later phase. The data model already leaves room for it.

## Contents

1. [Install](#install)
2. [Setting up a site like hbgo.app](#setting-up-a-site-like-hbgoapp)
3. [How URLs work](#how-urls-work)
4. [Browser language detection and Cloudflare](#browser-language-detection-and-cloudflare)
5. [Translating content](#translating-content)
6. [Language switcher](#language-switcher)
7. [Theme API](#theme-api)
8. [Strings, menus, template parts and widgets](#strings-menus-template-parts-and-widgets)
9. [Translated slugs and shared slugs](#translated-slugs-and-shared-slugs)
10. [SEO: hreflang, sitemaps, Yoast and Rank Math](#seo-hreflang-sitemaps-yoast-and-rank-math)
11. [DeepL](#deepl)
12. [XLIFF](#xliff)
13. [REST API](#rest-api)
14. [WP-CLI](#wp-cli)
15. [Hooks](#hooks)
16. [Security notes](#security-notes)
17. [Development and tests](#development-and-tests)

## Install

1. Download `mg-multilang-<version>.zip` from the
   [GitHub Releases](https://github.com/MGraphics/mg-multilang/releases), upload it under
   *Plugins → Add New → Upload Plugin*, then activate **MG Multilang**.
2. On activation the plugin creates two tables (`{prefix}mlang_groups`, `{prefix}mlang_strings`).
   It also creates the site language as the default language and gives it to existing content.
3. Open **Languages** in the admin menu.

The GitHub build updates itself from those Releases (bundled
[plugin-update-checker](https://github.com/YahnisElsts/plugin-update-checker), MIT). Define
`MG_MULTILANG_DISABLE_UPDATES` in `wp-config.php` to switch update checks off, or
`MG_MULTILANG_UPDATE_REPOSITORY` to use another repository. The `-wporg.zip` package is the
same plugin without the update checker.

Deactivating keeps all data. Deleting the plugin removes its tables, options and meta only
when **Settings → Uninstall** is ticked. Posts and pages themselves are never deleted.

## Setting up a site like hbgo.app

1. **Languages → Languages**: Polski (`pl`, `pl_PL`) as the default, then English (`en`,
   `en_GB`, flag `gb`) and Deutsch (`de`, `de_DE`). Choose from the preset list or fill in
   the fields.
2. **Languages → Settings**:
   - Translated content: Posts, Pages (and any custom post type).
   - Browser language detection: *Server redirect* (or *JavaScript redirect* when the home
     page must stay cacheable, see below).
   - Paths without language: `activate` and `.well-known` are there by default. Add any other
     app paths that must never get a prefix or a redirect.
3. Create the English and German pages: open a Polish page, use the **Language** panel in the
   editor sidebar, and click **Add**, **Duplicate** or **DeepL** next to a language.
4. **Settings → Reading**: set the Polish front page. Its translations are used automatically
   as the front pages of `/en/` and `/de/`.
5. Add the **Language switcher** block to the header template part, or use the PHP API.

Existing Polish URLs such as `/polityka-prywatnosci/` and `/usuniecie-konta/` do not change.

## How URLs work

- The default language has no prefix: `/`, `/kontakt/`, `/polityka-prywatnosci/`.
- Other languages use a directory: `/en/`, `/de/kontakt/`.
- `/pl/…` (the default language with a prefix) redirects permanently (301) to the unprefixed URL.
- A post opened under the wrong language prefix redirects (301) to its own URL.
- These paths are never prefixed or redirected: `wp-admin`, `wp-json`, `wp-login.php`,
  `wp-content`, `wp-includes`, `wp-cron.php`, `xmlrpc.php`, `robots.txt`, `favicon.ico`, any other
  `*.php` file, and every path in **Paths without language** (default `activate`, `.well-known`).
  Use the `mg_multilang_excluded_paths` filter for more.
- Queries on the front end show only content in the current language. To get every language,
  pass `'lang' => 'all'`; for one language, `'lang' => 'de'` (`WP_Query`, `get_posts`, `get_terms`).

## Browser language detection and Cloudflare

Detection is **off** by default. When it is on, it runs **only** on a first visit to the site
root `/`:

- GET or HEAD only, no query string, no bot user agent, no referer from the same site;
- the `mlang` cookie wins (the visitor's earlier choice), then `Accept-Language` with q-values
  and region fallback (`de-AT` → `de`);
- if the result is not the default language, the response is a **302** to `/en/` or `/de/` with
  `Cache-Control: private, no-store, max-age=0`, `Vary: Accept-Language, Cookie` and the
  `mlang` cookie (1 year, `SameSite=Lax`, `Secure` on HTTPS, readable by JS).

Deep links, `/activate`, `/.well-known/…`, POST requests, REST and admin are **never** redirected.
Clicking a switcher link stores the visitor's choice in the same cookie.

**Server mode** varies the root page by browser language. **Cloudflare ignores
`Vary: Accept-Language` on HTML**, so add a Cache Rule:

> *When* hostname equals `hbgo.app` **and** URI path equals `/` → *Cache eligibility:* Bypass cache.

The plugin also defines `DONOTCACHEPAGE` on the root for page-cache plugins.

**JavaScript mode** keeps `/` a normal cacheable 200 with no `Set-Cookie`. A tiny inline script
does the same checks in the browser and moves the visitor. Use it when the root must be
cached by the CDN.

## Translating content

**Block editor**: the **Language** panel in the document sidebar shows the post language and
its translations, with these actions:

- **Add**: opens a new draft that is linked to the source. Terms, custom fields and the featured
  image are copied from the source.
- **Duplicate**: a linked draft with the full content copied.
- **DeepL**: a linked draft translated by DeepL (when a key is configured).
- **Link existing** / **Unlink**: connect or disconnect posts that already exist.
- **Translate with DeepL** on an existing translation: a draft is updated in place; a published
  translation gets a *revision* to review, and the live page is not changed.
- **Keep content in sync**: title, content and excerpt are copied between the translations that
  have this toggle on.

**Classic editor**: the same through a meta box. **Lists**: a *Languages* column (own language,
existing translations, `+EN` to add one), a language filter, and bulk actions *Duplicate as
translation* and *Export XLIFF*. **Terms**: language field and translation links on the term
screens, plus a language filter above term lists.

**Sync** (*Settings → Synchronize between translations*) copies the chosen fields on every save:
taxonomies (mapped to the translated terms), custom fields, featured image, page template,
page order, parent (the translated parent), published date, comment and ping status, sticky and
post format. SEO titles and descriptions (Yoast, Rank Math) are never synced. Sync writes only to
translations the current user can edit, and sticky needs `edit_others_posts`.

**Media** (*Settings → Media*): alternative text, caption and title per language on the same
attachment. They are applied to `wp_get_attachment_image()`, captions and image blocks that still
carry the default alt.

## Language switcher

One renderer with four outputs:

- the **Language switcher** block (`mg-multilang/language-switcher`), with options for list or
  dropdown, name, code, flag, flag and name, or flag and code, hide current, and hide untranslated;
- a classic **widget**;
- a **menu item**: *Appearance → Menus → Language switcher*, with the CSS classes
  `mg-hide-current` and `mg-show-flags`;
- PHP: `mg_multilang_the_switcher()`.

Each link goes to the translation of the current page. If the page has no published translation,
the link goes to that language's home. Links carry `hreflang`, `lang` and `aria-current`.
The search query is URL-encoded; the request URI is never echoed.

## Theme API

All functions exist only while the plugin is active, so guard calls with `function_exists()` in
themes.

```php
mg_multilang_current_language();            // 'pl' | 'en' | 'de'
mg_multilang_current_language( 'locale' );  // 'pl_PL'; also 'name', 'hreflang', 'flag'
mg_multilang_default_language();            // 'pl'
mg_multilang_is_default_language();         // bool
mg_multilang_languages();                   // [ 'pl' => [ 'code', 'locale', 'name', 'hreflang', 'flag', 'rtl', 'order', 'active' ], … ]

mg_multilang_get_post_language( $post );            // 'en' or null
mg_multilang_get_translation( $post, 'de' );        // post ID or null (default: current language)
mg_multilang_get_translations( $post );             // [ 'pl' => 12, 'en' => 34 ]
mg_multilang_get_term_translation( $term, 'en' );   // term ID or null
mg_multilang_translated_permalink( $post, 'en' );   // URL of the translation, or the language home

mg_multilang_home_url( 'en' );   // https://hbgo.app/en/
mg_multilang_url( 'de' );        // URL of the current page in German (switcher logic)

mg_multilang_switcher_items( [ 'hide_current' => true ] ); // data for a custom switcher
echo mg_multilang_switcher( [ 'display' => 'dropdown', 'show' => 'flag_name' ] ); // escaped HTML
mg_multilang_the_switcher( [ 'show' => 'code', 'hide_current' => true ] );

mg_multilang_register_string( 'cta_button', 'Zacznij teraz', 'hbgo' );
echo esc_html( mg_multilang__( 'cta_button', 'hbgo' ) );

// Short aliases.
mlang_register_string( 'cta_button', 'Zacznij teraz', 'hbgo' );
echo esc_html( mlang__( 'cta_button', 'hbgo' ) );
mlang_e( 'cta_button', 'hbgo' );   // echoes esc_html()
mg_multilang()->router()->current(); // the plugin container, for anything else
```

Switcher arguments: `display` (`list` or `dropdown`), `show` (`name`, `code`, `flag`,
`flag_name` or `flag_code`), `hide_current` and `hide_untranslated`. Unknown values fall back to
the defaults.

## Strings, menus, template parts and widgets

- **Strings** (*Languages → Strings*): every string registered by the theme, plus the site title
  and tagline. Search, filter by group, translate per language. Translations may contain
  basic HTML (filtered by `wp_kses_post`); escape them when you print them. If a string's group is
  listed under *Settings → Text domains*, its translation also overrides the theme's `.mo` file
  for that text through `gettext`.
- **Menus**: every theme menu location gets one copy per extra language (`primary___en`,
  `primary___de`). Leave a copy empty to fall back to the default menu.
- **Template parts (FSE)**: create `header-en` and `header-de` next to `header`. On `/en/` the
  `header` part is replaced by `header-en` when it exists.
- **Blocks and widgets**: in the site editor and the widget editor, every block has a
  *Show this block in* setting in its sidebar, to show it in one language only.

## Translated slugs and shared slugs

*Languages → URL slugs*:

- **Shared slugs**: the same slug once per language (`/kontakt/` and `/de/kontakt/`).
- **Translated bases**: per-language bases for custom post types and their archives, taxonomies,
  author, search, pagination (`page`) and feeds. Example: `ksiazki` → `books` / `buecher`, so
  `/en/books/witcher/` and `/de/buecher/seite/2/`. Rewrite rules are regenerated automatically.
  Values are sanitized like slugs.

## SEO: hreflang, sitemaps, Yoast and Rank Math

- `<html lang>` and text direction follow the language.
- `hreflang` links for every language that has a **published** translation, plus `x-default` → the
  default-language URL, on every singular page and on each language home. Drafts, private and
  trashed translations never appear.
- Without an SEO plugin, the plugin also prints a canonical link on language homes and
  `og:locale` / `og:locale:alternate`.
- Core sitemaps split per language: `/wp-sitemap.xml` (Polish), `/en/wp-sitemap.xml`,
  `/de/wp-sitemap.xml`. Every index is listed in `robots.txt`.
- **Yoast SEO** and **Rank Math**: their sitemaps follow the URL language too
  (`/en/sitemap_index.xml`). Rank Math's sitemap cache is turned off, because its cache keys do
  not include the language. Canonical and `og:locale` come from the SEO plugin, which is already
  language-aware. Their home page title and description are registered as strings (group *SEO*).

## DeepL

Add the key to `wp-config.php`. It is the **only** place the plugin reads it from:

```php
define( 'MG_MULTILANG_DEEPL_KEY', 'your-key' );       // Pro key
define( 'MG_MULTILANG_DEEPL_KEY', 'your-key:fx' );    // Free key (uses api-free.deepl.com)
```

- The key is never stored in the database, never sent to the browser or the REST API, and never
  printed. The settings screen shows only *Key present* or *Key absent*, the formality, per-language
  glossary IDs and character usage. Error messages are logged without the key.
- Requests go from the server with TLS verification and a timeout, with `tag_handling=html`. Block
  comments are replaced by placeholders and restored. If DeepL drops one, nothing is saved.
- Results always land as a draft, or as a revision of a published translation.
- Machine translation needs `read_post` on the source and `edit_post` on the target (or the right to
  create a translation).

## XLIFF

- **Export**: the *Export XLIFF* bulk action on post lists (title, excerpt, one unit per top-level
  block, translatable meta from the `mg_multilang_translatable_meta` filter), or *Tools → Export
  strings*. XLIFF 2.0 (default) or 1.2.
- **Import**: *Tools → Import XLIFF* or `wp mlang xliff import`. A file is refused if it has a
  `DOCTYPE` or entities, or is larger than 5 MB. It is parsed with `LIBXML_NONET`. Content goes
  through `wp_kses_post`. New translations become drafts, and published ones get a revision. Each
  post needs `read_post` on the source and `edit_post` on the target. Strings need `manage_options`.

## REST API

Namespace `mg-multilang/v1`:

| Route | Method | Permission |
|---|---|---|
| `/languages` | GET | public (active languages only) |
| `/posts/{id}/translations` | GET | the post is public, or `read_post` |
| `/posts/{id}/translations` | POST `lang`, `mode` = `empty`, `duplicate` or `deepl` | `edit_post` on the source plus `create_posts` |
| `/posts/{id}/language` | POST `lang` | `edit_post` |
| `/posts/{id}/link` | POST `target` / DELETE | `edit_post` on both / on the post |
| `/posts/{id}/translation-of` | POST `source`, `lang` | `edit_post` on both, `read_post` on the source |
| `/posts/{id}/candidates` | GET `lang`, `search` | `edit_post`; lists only posts you can edit |
| `/posts/{id}/machine-translate` | POST `lang` | `read_post` on the source, `edit_post` on the target |
| `/posts/{id}/sync` | POST `enabled` | `edit_post` |
| `/terms/{id}/language` | POST `lang` | `edit_term` |
| `/terms/{id}/link` | POST `target` / DELETE | `edit_term` on both / on the term |

Translations the requester cannot read show as `{ "readable": false }`, with no ID or title.
Core routes (`/wp/v2/posts`, `/wp/v2/pages`, categories, tags, opted-in types) get a read-only
`lang` field, a `translations` field that lists only readable IDs, and a `?lang=` collection
parameter (`all` by default, so REST clients see every language unless they ask).

## WP-CLI

```sh
wp mlang lang list
wp mlang lang add en --locale=en_GB --name=English --flag=gb
wp mlang lang update en --order=1
wp mlang lang default pl
wp mlang lang delete fr              # refused while the language has content
wp mlang post get 12
wp mlang post set-lang 12 en
wp mlang post link 12 34
wp mlang post unlink 34
wp mlang post duplicate 12 de --copy-content
wp mlang term set-lang 5 de
wp mlang term link 5 9
wp mlang strings list
wp mlang strings set hbgo cta_button en "Get started"
wp mlang strings export strings.json
wp mlang strings import strings.json
wp mlang xliff export about-de.xliff --posts=12,14 --to=de
wp mlang xliff import about-de.xliff --user=admin
wp mlang deepl usage
wp mlang deepl translate 12 14 --to=de --user=admin
wp mlang assign-default          # give the default language to content without one
```

Commands that save translations (`xliff import`, `deepl translate`) check capabilities like the
admin screens do, so run them with `--user=<editor or admin>`.

## Hooks

| Hook | Type | Purpose |
|---|---|---|
| `mg_multilang_post_types` | filter | translated post types (default from settings) |
| `mg_multilang_taxonomies` | filter | translated taxonomies |
| `mg_multilang_excluded_paths` | filter | extra paths that never get a language |
| `mg_multilang_switcher_items` | filter | switcher items before rendering |
| `mg_multilang_hreflang` | filter | hreflang alternates (`hreflang` => URL) |
| `mg_multilang_copy_meta` | filter | whether a meta key is copied on duplicate and sync |
| `mg_multilang_translatable_meta` | filter | meta keys exported to XLIFF and translated |
| `mg_multilang_exit_after_redirect` | filter | used by tests to avoid `exit` |
| `mg_multilang_languages_saved` | action | languages changed |
| `mg_multilang_settings_saved` | action | settings changed |
| `mg_multilang_post_language_set` | action | a post got a language |
| `mg_multilang_linked` | action | two objects were linked |
| `mg_multilang_translation_created` | action | a translation draft was created |

## Security notes

The design follows the lessons of the Polylang CVEs of 2025–2026 (research report §3).
Each rule has its own tests in `tests/phpunit/Security*Test.php` and the E2E suite.

1. **Object-level checks.** Every handler that receives a post or term ID checks `read_post`,
   `edit_post` or `edit_term` on *that* object, never only `edit_posts`. A role matrix (anonymous,
   subscriber, contributor, author, editor, administrator) runs against every REST route and every
   admin form.
2. **Nonces.** Admin forms post to `admin-post.php` with `check_admin_referer`. The editor uses
   REST with the `X-WP-Nonce` cookie nonce. No AJAX handlers. GET requests never change state:
   the *Add translation* link only pre-fills the form.
3. **REST permission callbacks.** Only `/languages` is public. Every route declares sanitized and
   validated arguments.
4. **No PHP serialization.** Languages and settings are JSON. Groups are integers in their own
   table. Meta is copied with `get_post_meta( …, false )` and written back unchanged. A grep gate
   (`bin/gate-unserialize.sh`) fails the build on `unserialize(` in plugin code.
5. **Locked language taxonomy.** `mlang_language` is private, not in REST, not in the UI, every
   capability maps to `manage_options`. Writes that do not come through the plugin API, such as
   `tax_input`, are reverted.
6. **Escaping.** Every value is escaped at output. Block attributes are checked against an
   allowlist. HTML is changed with `WP_HTML_Tag_Processor`, never with regexes. Switcher URLs are
   built from permalinks, never from `REQUEST_URI`, and never pass through `do_shortcode`.
7. **Cookies and redirects.** The cookie must match an active language. Redirects use
   `wp_safe_redirect` to URLs built from the language map. Detection redirects are 302 with
   `private, no-store`.
8. **Secrets.** The DeepL key comes only from `MG_MULTILANG_DEEPL_KEY` in `wp-config.php` (see
   [DeepL](#deepl)).
9. **XML imports.** XLIFF is parsed without DTDs or entities, with `LIBXML_NONET` and a 5 MB cap.
   Imports are filtered with `wp_kses_post` and land as drafts or revisions.
10. **Regex safety.** No user-supplied patterns. `Accept-Language` is capped at 256 characters
    and 10 tags, and parsed with anchored, bounded patterns. Translated slugs are sanitized and
    `preg_quote`d before they reach rewrite rules.
11. **CI gates.** `composer ci` runs the grep gate, PHPCS (WordPress-Extra plus every
    `WordPress.Security` sniff, with no baseline), PHPStan (level 5 with the WordPress extension)
    and PHPUnit.

## Development and tests

No Docker and no MySQL are needed. The test environment is WordPress plus the SQLite Database
Integration drop-in, kept in the gitignored `.test-env/` folder.

```sh
composer install
bin/setup-test-env.sh          # downloads WordPress 7.2 + SQLite into .test-env/
composer ci                    # unserialize gate, PHPCS, PHPStan, PHPUnit
composer test                  # PHPUnit only (WordPress test suite, about 160 tests)

npm install
npx playwright test            # starts bin/serve-e2e.sh (php -S on 127.0.0.1:8899) and runs the E2E suite
E2E_OUTPUT_DIR=/some/dir npx playwright test   # keep traces, results and header snapshots elsewhere

composer i18n                  # regenerate the POT, update the PO files, build MO, JSON and PHP
```

**Release.** `bin/build.sh` builds `build/mg-multilang-<version>.zip` (GitHub, with the update
checker) and `build/mg-multilang-<version>-wporg.zip`; it refuses a version mismatch between the
plugin header, `MG_MULTILANG_VERSION` and the `Stable tag` in `readme.txt`.
`tests/build/update-check.sh build/mg-multilang-<version>.zip` installs the package in a fresh
WordPress and runs its update check against a release fixture. The GitHub workflow
(`.github/workflows/release.yml`) runs the tests, the E2E suite and the build on every push; a tag
`v<version>` publishes both packages as a GitHub Release.

`bin/setup-test-env.sh --reset` reinstalls the WordPress copies and keeps the downloads. The
environment folder must be named `.test-env` or `mg-multilang-env`.

E2E specs (`tests/e2e/`):
- `detection.spec.mjs`: the 302, cookie, bots, deep links, `/activate`, `/.well-known/`, POST and REST, `/pl/` → 301, plus a header snapshot.
- `detect-js.spec.mjs`: JavaScript detection mode.
- `frontend.spec.mjs`: hreflang, the switcher and its fallback, cookie on click, front pages, and the escaped search query.
- `admin.spec.mjs`: the Polish admin, the DeepL key never shown, the nonce on settings, and the *Add translation* flow in the block editor.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
