=== VSA Smart SEO Suite ===
Contributors: dsvakola
Tags: seo, schema, sitemap, redirects, indexnow
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.6.2
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

100% free, modular SEO suite with live on-page analyzer, unlimited keywords, JSON-LD schema, XML sitemaps, IndexNow, redirects, and 404 monitor.

== Description ==

**VSA Smart SEO Suite** is a complete, 100% free WordPress SEO plugin developed by **Prof. Dattaraj S. Vidyasagar** and **Prof. Yash Vidyasagar** for **Vidyasagar Academy** ([https://vsa.edu.in/](https://vsa.edu.in/)).

Every feature is unlocked out of the box with zero paid subscriptions, zero feature paywalls, and zero upgrade nags.

= Core Features (Modular — Toggle Only What You Need) =

* **Live On-Page SEO & Readability Analyzer (0-100 Score):** Works in both the Gutenberg Block Editor (React sidebar + live toolbar score badge) and Classic Editor / Elementor metabox, with unlimited focus keywords and Pillar Content support.
* **Dynamic Titles, Meta, Canonical & Social Cards:** Global templates with dynamic variables, robots meta control, Open Graph, and Twitter/X Cards with live SERP preview.
* **Connected JSON-LD Schema Graph:** Article, BlogPosting, Course, Product (WooCommerce integration), FAQPage, HowTo, LocalBusiness, Organization, VideoObject, and BreadcrumbList.
* **XML Sitemaps & IndexNow:** Styled XML sitemaps for posts, pages, custom post types, taxonomies, images, news, and video, plus instant IndexNow submission.
* **Redirections & Auto-Pruned 404 Monitor:** 301/302/307/410/451 redirects, regex matching, automatic slug-change redirects, and lightweight aggregated 404 logging designed for shared hosting.
* **Image SEO, Breadcrumbs & Link Counter:** Non-destructive alt/title fallback templates, `[vsa_seo_breadcrumbs]` shortcode, and internal link counting & suggestions.
* **Setup Wizard & One-Click Importer:** Migrate titles, descriptions, focus keywords, canonicals, and redirects safely in batches.
* **Optional BYOK Content AI:** Bring your own Google Gemini or OpenAI API key for title, description, FAQ and outline suggestions.

= Support =

For help and feedback, contact `softinquiry@vsa.edu.in` or visit [https://vsa.edu.in/](https://vsa.edu.in/).

== External services ==

All external integrations in VSA Smart SEO Suite are **strictly optional (opt-in)** and disabled by default. No external request is ever sent unless you explicitly enable and configure the corresponding feature:

1. **IndexNow (`https://api.indexnow.org/indexnow`)**
   * When enabled in Instant Indexing, newly published or updated post URLs (along with your auto-generated IndexNow verification key) are submitted to IndexNow to notify participating search engines.
   * Terms & Privacy: [https://www.indexnow.org/terms](https://www.indexnow.org/terms)

2. **Google Gemini API (`https://generativelanguage.googleapis.com/`) — Optional BYOK**
   * Only used when you enter your own Google Gemini API key and click an AI suggestion button in the editor. Sends the post title, excerpt/content snippet, and focus keyword you choose to generate SEO title, meta description, FAQ, or outline suggestions.
   * Terms & Privacy: [https://ai.google.dev/gemini-api/terms](https://ai.google.dev/gemini-api/terms)

3. **OpenAI API (`https://api.openai.com/`) — Optional BYOK**
   * Only used when you select OpenAI, enter your own OpenAI API key, and click an AI suggestion button in the editor.
   * Terms & Privacy: [https://openai.com/policies/terms-of-use](https://openai.com/policies/terms-of-use)


Full policy: https://github.com/dsvakola/VSA-Smart-SEO-Suite/blob/main/privacy-policy.md

== Installation ==

1. Upload the `vsa-smart-seo-suite` folder to `/wp-content/plugins/` or install via the WordPress Plugins screen.
2. Activate **VSA Smart SEO Suite** through the **Plugins** menu in WordPress.
3. Open **VSA Smart SEO** in the admin menu to enable or disable modules, run the Setup Wizard, or import settings.

== Frequently Asked Questions ==

= Is any feature locked behind a paid plan? =
No. Every module and feature is 100% free and unlocked with zero upsells or upgrade banners.

= Does it work on shared hosting? =
Yes. Database tables are indexed and 404 logs are aggregated and automatically pruned so your database stays lightweight on shared cPanel hosting.

== Changelog ==

= 1.6.2 =
* Security: the text of password-protected posts no longer appears in meta descriptions, social tags, schema or the Smart 404 page.
* Fix: Undo in Auto SEO Audit reverses only the fix and keeps every edit made afterwards.
* Fix: redirects and the 404 Monitor work with addresses in Marathi, Hindi, accented letters and spaces.
* Fix: redirect loops of any length are refused, including loops between prefix and regex rules.
* Fix: importing the same redirects again no longer creates duplicate rules. A changed rule is updated.
* Fix: Auto SEO Audit gives the same score as the editor when the site name contains "&" or quotes.
* New: settings can be restored from the downloaded backup file (Import & Export tab). The file now holds the Related Posts, Statistics and Auto SEO Audit settings too.

= 1.6.1 =
* Fix: the video and news sitemaps are always valid XML. Descriptions with "..." no longer break them.
* Fix: the robots tag prints the values of max-snippet and max-video-preview.
* Fix: the posts page (Blog) has its own title and description instead of repeating those of the homepage.
* Fix: category, tag and other archive URLs in schema match the canonical URL.
* Fix: WooCommerce no longer adds extra copies of the breadcrumb schema.
* Fix: IndexNow uses another key address when the host blocks the .txt key file.
* New: sitemaps open as a page with clickable links in every browser, including Chrome 158 and later. Search engines still receive XML.
* New: cart, checkout, account and thank-you pages are set to noindex and left out of the sitemaps (Titles & Meta tab, on by default).

= 1.6.0 =
* New: Smart 404 page (Related Posts tab, off by default). A missing link shows posts that match its words as cards, filled up with the latest posts, plus a search box when the theme has none. Works with classic and block themes.
* Change: the "Recently Fixed" list was removed from the Auto SEO Audit tab.

= 1.5.3 =
* Fix: alt text and meta descriptions built from long titles are now cut by whole characters, so titles in any script never produce an empty alt.
* Fix: the audit no longer stops at a post it cannot read. Such posts are skipped, listed with a link, and the audit carries on.
* New: with "Score Automatically" on, an unscored post gets its score as soon as it is opened in the editor (block or classic), and the Posts/Pages list fills in every N/A row on the screen. Only the score is stored; content is never changed.

= 1.5.2 =
* Fix: the Auto SEO Audit "Fix" button no longer fails when another plugin prints scripts while posts are saved. Fixes now write only the changed content and keep their own undo record.
* New: "Recently Fixed" list in the Auto SEO Audit tab with an Undo button for each post.
* Fix: the Images Without Alt Text list drops posts that were already fixed elsewhere.
* Code quality: passes Plugin Check (no errors or warnings), WordPress Coding Standards (PHPCS) and PHPStan level 5. Safer database queries in the image sitemap, link counter and redirects, no ini_set() calls, and no post__not_in queries.

= 1.5.1 =
* Fix: the Auto SEO Audit now works at a gentle pace (3 posts at a time with a pause), so hosting firewalls no longer block the admin after a large audit. If the host still answers with a web page instead of data, the audit pauses, retries once and then stops with a clear message; press the button again later to continue.
* Fix: "Score Automatically" on the Posts/Pages list now scores at most 6 rows per visit.
* Fix: titles with apostrophes (for example Norton's Theorem) show correctly in the audit.

= 1.5.0 =
* New: Auto SEO Audit module (off by default). Scores every post and page (published and, optionally, drafts) with the same checks as the editor, so "N/A" scores in the Posts and Pages lists are filled in. Runs a few posts at a time and can be stopped and resumed.
* New: optional "Score Automatically" setting fills N/A scores on the Posts/Pages list screen you open. It never edits content.
* New: finds featured and embedded images without alt text. Optional, separately switched fixes (off by default) for alt text and for empty meta descriptions, with a preview before saving and Undo for each post.
* Fix: admin screens now work with plain (non-pretty) permalinks for requests that use query parameters.

= 1.4.0 =
* New: Website Statistics module (off by default). Cookie-free page views, unique visitors, views per visitor, visits from search engines, traffic sources, referring websites, entry pages, devices, browsers, operating systems, countries (when your host or CDN provides them) and 404 trends, with Today / 7 / 30 / 90 days / 12 months ranges and comparison with the previous period.
* Works with page caching, filters bots and crawlers, stores only daily totals, and deletes old data automatically.

= 1.3.2 =
* Added: privacy-policy.md and a link on the Credits tab.
* Removed: the Google Search Console statistics feature (tab, module, setup and stored credentials). A built-in visitor statistics module is planned instead.

= 1.2.1 =
* Fixed: Post sitemaps listed sticky (often old) posts first; entries are now ordered by last modification, newest first.
* New: Dedicated image sitemap (image-sitemap.xml) listed in the sitemap index.
* Fixed: The Import & Export tab no longer pops its buttons in late; detection is cached and pre-loaded.
* Changed: Removed the "Active in Core (Phase 1)" badge from module cards.

= 1.2.0 =
* New: Related Posts module. Cards with featured image, H4 title, short excerpt and Read More, matched by shared categories and/or tags, with its own settings tab and the [vsa_seo_related_posts] shortcode.
* Improved: Internal link suggestions now combine keyword and title matches, shared categories/tags, pillar content and landing pages across all public post types, ranked by relevance.
* Fixed: %category% and %date% variables were saved as "tegory%" and "te%" because WordPress strips "%ca"/"%da" as percent-encoding. Saved templates are repaired on upgrade.
* Fixed: Custom taxonomy archives (for example a "series") now fill the %category% variable.

= 1.1.1 =
* Fixed: Redirect and Delete buttons stay side by side in the 404 Monitor and Redirections tables.
* Improved: 404 Monitor now ignores harmless browser/crawler probes (.well-known, wp-login, xmlrpc, favicons, etc.) and cleans such existing entries.
* Fixed: Role Manager no longer needs horizontal scrolling (roles are listed as rows).
* Improved: Credits logo is much smaller and lazy-loaded.
* Improved: Content AI results are returned as clean plain text (no Markdown symbols) with a "Copy as plain text" button.

= 1.1.0 =
* Fixed: Classic editor and importer no longer corrupt non-Latin keywords, quotes or schema JSON when saving.
* Fixed: "Discourage search engines" is now respected; global Posts/Pages noindex defaults now apply.
* Fixed: Redirects: loops on slug revert, prefix boundaries, query-string URLs, validation when editing; regex backtracking is bounded.
* Fixed: Editors with Redirect/Analytics capabilities can open their pages; admin submenu highlighting.
* Fixed: IndexNow key file and sitemap rewrite rules are rebuilt automatically; /wp-sitemap.xml redirects to the VSA sitemap.
* Fixed: Partial settings saves no longer reset other settings; auto alt text keeps decorative images and skips empty templates.
* Fixed: HTML entities in JSON-LD, duplicate titles on paginated pages, missing canonicals on archives, "Protected:" in SEO titles.
* Improved: Editor analysis is debounced and no longer marks posts as changed on open; analyzer uses an inert parser.
* Improved: Redirect lookup cache, 404 log cap enforced continuously, sitemap cache invalidation, background IndexNow pings, batched link indexing with automatic re-scan.
* Security: API keys stored in a separate non-autoloaded option; Gemini key sent in a header; Content AI hourly limit; Authors no longer get Content AI by default; stricter JSON-LD encoding; IndexNow limited to own-site URLs.
* Sitemaps: empty video sitemap hidden, absolute image URLs, protected/redirected/canonicalised posts excluded.
* Added: Open Graph article times, Article author URL, deepest-category breadcrumbs, WooCommerce product category breadcrumbs.
* Uninstall now also removes capabilities, caches and new options.

= 1.0.2 =
* Updated default Google Gemini model to `gemini-3.5-flash-lite` (with automatic migration from `gemini-2.5-flash`) for new Gemini API keys.

= 1.0.1 =
* Applied custom Option 1 plugin icon and updated WordPress.org branding assets.
* Fixed Gutenberg toolbar pill wrapping and React inline style props inside PluginSidebar.
* Fixed blank-post SEO score starting at 0/100 and ensured Robots "Index" checkbox defaults to checked on new posts.
* Added beginner step-by-step guides, API key setup links, Copy Redirect URI button, and Test AI Key check in Content AI (BYOK).

= 1.0.0 =
* Initial release of VSA Smart SEO Suite core framework, modular settings dashboard, database schema, and role manager.
