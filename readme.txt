=== MG Multilang ===
Contributors: mgraphics
Tags: multilingual, translation, language switcher, hreflang, deepl
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A multilingual site in one plugin: languages in directories, translated posts, pages and terms, a switcher, browser detection, hreflang, sitemaps, strings, DeepL and XLIFF.

== Description ==

MG Multilang makes a WordPress site multilingual with language directories: the default language keeps its addresses without a prefix (`/`, `/contact/`), other languages live under `/en/`, `/de/` and so on.

**Languages and URLs**

* Any number of languages with code, WordPress locale, name, flag, hreflang, order and right-to-left script. Presets for common languages.
* The default language has no prefix, so existing addresses do not change. `/pl/…` (the default language with a prefix) redirects to the unprefixed address.
* Paths that never get a language or a redirect: `wp-admin`, `wp-json`, `wp-login.php`, every `*.php` file and your own list (by default `activate` and `.well-known`).
* Front-end queries show only content in the current language; `lang=all` or `lang=de` in `WP_Query` and `get_terms` when you need something else.

**Translating content**

* Posts, pages, custom post types, categories, tags and custom taxonomies.
* A Language panel in the block editor (and a meta box in the classic editor): add a translation, duplicate the post into another language, translate it with DeepL, link or unlink existing posts.
* A Languages column, a language filter and the bulk actions "Duplicate as translation" and "Export XLIFF" in post lists; language fields and filters on term screens.
* Synchronization between translations: taxonomies (mapped to the translated terms), custom fields, featured image, template, order, parent, date, comment status, sticky, post format; optionally title and content.
* Media: alternative text, caption and title per language on the same file.

**Front end**

* Language switcher as a block, a widget, a menu item and a PHP function: list or dropdown, names, codes or flags, hide the current language or untranslated ones. Links point to the translation of the current page, or to the language's home page.
* Browser language detection (off by default) only on a first visit of the home page: the visitor's earlier choice first, then `Accept-Language`; a private 302 redirect, never for deep links, bots or visitors from your own site. A JavaScript mode keeps the home page cacheable.
* `<html lang>`, hreflang links with x-default on every page, canonical and og:locale when no SEO plugin prints them.
* Core sitemaps per language (`/wp-sitemap.xml`, `/en/wp-sitemap.xml`), listed in robots.txt.
* Menu locations per language, per-language template parts (`header-en`), and a language setting on every block in the site and widget editors.

**Pro features included**

* Translated URL bases for custom post types, taxonomies, author, search, pagination and feeds (`/de/buecher/seite/2/`), and shared slugs (the same slug once per language).
* String translation for the site title, tagline, theme and plugin strings (`mg_multilang_register_string()`, `mlang__()`), optionally overriding the theme's `.mo` files.
* DeepL machine translation: the key is read only from `wp-config.php`. Results always land as a draft or as a revision of a published translation.
* XLIFF 1.2 and 2.0 export and import of posts and strings.
* Yoast SEO and Rank Math: sitemaps per language, translated home page title and description.
* REST API (`mg-multilang/v1`, plus `lang` and `translations` on core routes) and WP-CLI (`wp mlang`).

**Security**

Every request that touches a post or term checks the capability on that very object (`read_post`, `edit_post`, `edit_term`); forms use nonces; nothing is stored as serialized PHP (settings are JSON, translation links live in their own table); output is escaped; XLIFF files with a DOCTYPE or entities are refused. The plugin's test suite checks every route and form for every role from visitor to administrator.

**Updates**

The GitHub build updates itself from the Releases of github.com/MGraphics/mg-multilang (define `MG_MULTILANG_DISABLE_UPDATES` to switch that off, `MG_MULTILANG_UPDATE_REPOSITORY` to use another repository).

= Constants for wp-config.php =

* `MG_MULTILANG_DEEPL_KEY`: DeepL API key. Free keys end with `:fx` and use the free endpoint.
* `MG_MULTILANG_DISABLE_UPDATES`, `MG_MULTILANG_UPDATE_REPOSITORY`: updates from GitHub.

No data is sent anywhere except to DeepL, and only when you start a machine translation; nothing is tracked.

= Po polsku =

MG Multilang robi z WordPressa stronę wielojęzyczną z językami w katalogach: język domyślny zachowuje adresy bez prefiksu, pozostałe języki są pod `/en/`, `/de/` itd. Tłumaczysz wpisy, strony, własne typy treści i taksonomie z panelu Język w edytorze (dodaj, duplikuj, przetłumacz przez DeepL, powiąż istniejący wpis). Przełącznik języka działa jako blok, widżet, pozycja menu i funkcja PHP. Wykrywanie języka przeglądarki działa tylko przy pierwszej wizycie na stronie głównej, z przekierowaniem 302, nigdy dla głębokich linków ani botów. Wtyczka dodaje hreflang z x-default, mapy witryny dla każdego języka, tłumaczenie tekstów motywu, tłumaczone bazy adresów, synchronizację pól, tłumaczenie mediów, XLIFF, integrację z Yoast SEO i Rank Math, REST API i WP-CLI. Klucz DeepL podajesz tylko w wp-config.php. Panel administracyjny jest w pełni przetłumaczony na polski.

== Installation ==

1. Upload the plugin and activate it (Plugins → Add New → Upload Plugin). The site language becomes the default language of all existing content.
2. Open Languages → Languages and add the other languages.
3. Under Languages → Settings choose the translated content types and taxonomies, and switch on browser detection if you want it.
4. Open a post or page and use the Language panel in the editor sidebar to add translations.
5. Add the Language switcher block to the header (or use `mg_multilang_the_switcher()` in a classic theme).

Behind Cloudflare with server-side detection, add a Cache Rule that bypasses the cache for the exact home path `/`, because Cloudflare ignores `Vary: Accept-Language`. Or use the JavaScript detection mode.

== Frequently Asked Questions ==

= Do my current addresses change? =

No. The default language keeps its addresses without a prefix. Only the new languages get `/en/`, `/de/` and so on.

= What happens when a page has no translation? =

The switcher links to that language's home page, and no hreflang link is printed for the missing language.

= Where do I put the DeepL key? =

In `wp-config.php`: `define( 'MG_MULTILANG_DEEPL_KEY', 'your-key' );`. The key is never stored in the database or shown in the admin; the settings screen shows only whether it is present.

= How do I get the URL of the current page in another language in a theme? =

`mg_multilang_url( 'en' )`. See also `mg_multilang_current_language()`, `mg_multilang_get_translation()` and `mg_multilang_switcher()`.

= What happens when I deactivate or delete the plugin? =

Deactivating keeps all languages and links. Deleting the plugin removes its tables and settings only if "Delete languages, translation links and strings when the plugin is deleted" is ticked in the settings. Posts and pages themselves are never deleted.

== Changelog ==

= 1.0.0 =
* First release: languages in directories with the default language unprefixed; translated posts, pages, custom post types and terms; block editor panel, classic meta box, list columns, filters and bulk actions; language switcher block, widget, menu item and PHP API; browser detection (server or JavaScript); hreflang with x-default, canonical and og:locale; sitemaps per language; string translation; menus, template parts and block visibility per language; duplicate and sync; translated and shared slugs; media translation; DeepL; XLIFF 1.2 and 2.0; Yoast SEO and Rank Math; REST API; WP-CLI; GitHub updates; Polish translation.
