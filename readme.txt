=== VSA Smart SEO Suite ===
Contributors: vsacad
Tags: seo, schema, sitemap, redirects, indexnow
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.7.1
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

SEO in plain words: a score while you write, titles and descriptions, sitemaps, schema, redirects and visitor statistics. Everything is free.

== Description ==

**VSA Smart SEO Suite** helps search engines to find and understand your website, and tells you in plain words what to improve. You need no SEO knowledge to start: a short Setup Wizard asks a few questions about your site, and sensible defaults do the rest.

Every feature is free. There is no paid version, no account and no advertising.

= While you write =

* **SEO score from 0 to 100**, in the block editor and in the classic editor. A list of checks says what is good and what to change. You can use as many focus keywords as you like.
* **Preview for Google and social media.** See how the title, the description and the picture of a post look before you publish it, and change them right there.
* **Links to your other posts**, suggested from the keyword, the title, the categories and the tags.

= For the whole site =

* **Titles and descriptions** for every kind of page, made from patterns such as "title - site name". Examples from your own site show the result.
* **Social sharing:** the title, text and picture that appear when a link is shared on Facebook, WhatsApp or X.
* **Sitemaps** for posts, pages, products and other content types, categories, tags, images, news and videos. You can open them in the browser and read them as a list.
* **Schema** in simple forms, without code: article, product, course, event, recipe, job, local business, video and more. The data of WooCommerce products is used automatically.
* **Redirects** from old addresses to new ones, with import and export as a CSV file. When you change the address of a post, the redirect is made for you.
* **404 Monitor:** see which missing pages visitors tried to open, then send them to the right page or mark the address as gone.
* **Site check:** the dashboard looks for common mistakes that keep a website out of Google and says how to correct them.
* **Breadcrumbs** as a block or with the shortcode `[vsa_seo_breadcrumbs]`.
* **Image SEO:** images without alt text get one from the title of the page. Your posts and your media library stay as they are.
* **Import** from Rank Math and Yoast SEO, and a backup of your settings as a file.
* **Role Manager:** choose which users may use which SEO feature.

= Optional, off until you switch it on =

* **Auto SEO Audit:** scores all posts and pages in one go and finds images without alt text. It changes nothing unless you allow it, and every change can be undone.
* **Website Statistics:** page views, visitors, popular pages and where visitors come from. Counted on your own server, without cookies.
* **Related Posts and a helpful 404 page:** cards with similar posts below each post and on the "Page not found" page.
* **Instant Indexing (IndexNow):** tells Bing, Yandex and other search engines about new and changed pages. Google does not take part in IndexNow.
* **Content AI:** suggests titles, descriptions, questions and outlines, with your own Google Gemini or OpenAI key.

= Who makes it =

**Prof. Dattaraj S. Vidyasagar** and **Prof. Yash D. Vidyasagar** develop the plugin for **Vidyasagar Academy** ([https://vsa.edu.in/software/](https://vsa.edu.in/software/)). For questions and ideas, write to `softinquiry@vsa.edu.in`.

== External services ==

The plugin works without any external service. The three services below are **optional and switched off by default**. Nothing is sent to them until you switch on the feature, and nothing is ever sent to the developers of this plugin.

1. **IndexNow** (`https://api.indexnow.org/indexnow`) tells participating search engines, such as Bing and Yandex, that a page is new or has changed.
   * What is sent: the domain of your site, your IndexNow key, the address of the key file, and the addresses of the pages.
   * When: only with the Instant Indexing module on. Either when you press "Send to IndexNow", or, if you tick "Automatic", when a post or page is published or changed.
   * Terms, including the privacy section: [https://www.indexnow.org/terms](https://www.indexnow.org/terms)

2. **Google Gemini API** (`https://generativelanguage.googleapis.com/`) writes the suggestions of Content AI if you choose Google Gemini.
   * What is sent: your API key, the title, the focus keyword and the first 800 characters of the post, with the request not to store them.
   * When: only with the Content AI module on and your own key saved, each time you press an AI button in the editor. The button "Test the Saved Key" sends a short sample text.
   * Terms: [https://ai.google.dev/gemini-api/terms](https://ai.google.dev/gemini-api/terms)
   * Privacy policy: [https://policies.google.com/privacy](https://policies.google.com/privacy)

3. **OpenAI API** (`https://api.openai.com/`) writes the suggestions of Content AI if you choose OpenAI.
   * What is sent and when: the same as for Google Gemini, with your own OpenAI key.
   * Terms: [https://openai.com/policies/services-agreement/](https://openai.com/policies/services-agreement/)
   * Privacy policy: [https://openai.com/policies/privacy-policy/](https://openai.com/policies/privacy-policy/)

Privacy policy of this plugin: [https://github.com/dsvakola/VSA-Smart-SEO-Suite/blob/main/privacy-policy.md](https://github.com/dsvakola/VSA-Smart-SEO-Suite/blob/main/privacy-policy.md)

== Installation ==

1. In WordPress, open **Plugins > Add New Plugin** and search for "VSA Smart SEO Suite". Press **Install Now**, then **Activate**. If you have the zip file, use **Upload Plugin** on the same screen.
2. Press **Start the Setup Wizard** in the welcome message, or open **VSA Smart SEO > Setup Wizard**. Every question can be skipped and changed later.
3. Have you used Rank Math or Yoast SEO before? Take over your texts in the second step of the wizard, then deactivate the other plugin.
4. Tell Google about your sitemap. **VSA Smart SEO > Sitemaps & IndexNow** shows its address and explains each step in Google Search Console.
5. Open a post, choose a focus keyword in the box or sidebar **VSA Smart SEO**, and follow the tips.

== Frequently Asked Questions ==

= I am new to SEO. What should I do first? =
Go through the Setup Wizard, then tell Google about your sitemap (the tab "Sitemaps & IndexNow" explains it). After that, choose a focus keyword for each important post: the word or phrase that people type into Google to find it, for example "chocolate cake recipe". The score then tells you what to improve.

= When will I see a result in Google? =
Search engines visit a site in their own time, so it can take days or weeks until a change shows. No plugin can promise a certain position.

= Does a score of 100 bring me to the first place? =
No. The score is a checklist for well-made pages, not a mark from Google. Helpful content and links from other websites count for more. A good score makes sure that nothing simple stands in the way.

= Can I use it together with another SEO plugin? =
Use only one SEO plugin at a time, because two of them write every title and description twice. The import takes over your texts from Rank Math and Yoast SEO. What you have already entered in this plugin stays, and the data of the other plugin is not changed.

= Will Google show stars, prices or questions below my result? =
Schema makes this possible, but Google decides when to show it, and only for some types, such as products, recipes, events, jobs, videos and local businesses. Google no longer shows it for questions and answers (FAQ) and step-by-step guides (How-To). Other services can still read those types.

= Is any feature locked behind a paid plan? =
No. Every feature is free.

= Does it work on shared hosting? =
Yes. Long lists are processed in small steps, and old entries of the 404 Monitor and the statistics are deleted automatically.

= Does it set cookies or track visitors? =
It sets no cookies. The optional Website Statistics count visits on your own server and keep only daily totals.

= Is my data deleted with the plugin? =
Only if you want that. Tick "Remove All Data" under General Settings before you delete the plugin. Otherwise your settings and SEO texts stay in the database for a later installation.

== Changelog ==

= 1.7.1 =
* New: select several entries of the 404 Monitor and delete them together.
* New: the button "Gone (410)" in the 404 Monitor tells search engines that a page was deleted for good.
* New: the 404 Monitor leaves out more addresses that only bots try, such as /webshell. If you want to see them, switch off "Addresses Tried by Bots" in the General Settings.
* Change: when several visitors come right after an update of the plugin, its data is brought up to date only once.

= 1.7.0 =
Security:

* Words typed into the site search can no longer add HTML to the page title.
* A visitor can no longer use a regex redirect to be sent to a website of their choice.

New:

* All settings are explained in plain words. A welcome message, a shorter Setup Wizard and a site check on the dashboard help with the start.
* One new panel for the block editor and the classic editor: clear tips, several focus keywords at once (separated by commas), and a preview for Google and social media that changes while you type. It also opens in WordPress 6.2 to 6.5, where the old sidebar did not.
* Examples from your own site below every title pattern, and fields for the verification codes of Google and Bing.
* The lists of posts and pages can be sorted by the SEO score. Long lists of redirects, 404 errors and audit results have pages.
* A redirect can be switched off without deleting it.
* A shared link without a chosen picture uses the first picture of the post or the logo of the site.

Editor:

* Authors who may not edit the advanced SEO fields can save their posts in the block editor.
* Undo works in the block editor while the SEO sidebar is open, and text being typed in the SEO boxes is no longer lost.
* Saving a post no longer stores empty SEO fields, so the settings for all posts and pages apply to it.
* The SEO score finds a keyword only as a whole word ("art" is not found in "start"), so scores can change a little. "Score Everything Again" in the Auto SEO Audit refreshes them.

Titles, schema and sitemaps:

* The WooCommerce shop page uses its own title, description and robots settings.
* Correct main addresses (canonical URLs) of page 2 and later, and of addresses with extra parameters.
* Empty variables leave no stray separator in titles. Shortcodes and video addresses stay out of descriptions.
* No double social tags beside Jetpack.
* Forms for all schema types, with explanations. The details of WooCommerce products are kept, times are used as typed, and an added FAQ or video no longer replaces the product or article. Error pages have no schema.
* A sitemap page that does not exist answers "not found", the homepage is always listed, and image addresses are correct. The video sitemap covers every post with an embedded video.

Redirects, import and other modules:

* Redirects pass on the extra parameters of the address. In WordPress installed in a subfolder, a new address such as /about/ means a page of that site.
* The import from Rank Math and Yoast SEO brings over all redirects and settings, converts variables and keeps what you have already entered.
* Links written without the domain are counted as internal links. Related posts, link suggestions and the 404 page need fewer database queries.
* Visits from Gmail or Google Classroom no longer count as visits from a search engine.
* The Auto SEO Audit leaves the background of Cover blocks and the blocks of other plugins alone. Image texts made from file names leave out sizes such as 1024x576.
* Content AI uses the OpenAI model gpt-6-luna by default, because OpenAI ends gpt-4o-mini in January 2027. Both providers are asked not to store requests.
* After deactivation the WordPress sitemap works again. "Remove All Data" removes everything, also on a network of sites.
* No screen scrolls sideways on narrow windows. With unsaved changes, the Save button stays in view, and leaving the page asks first.

= 1.6.2 =
* Security: the text of password-protected posts no longer appears in meta descriptions, social tags, schema or the Smart 404 page.
* Fix: Undo in Auto SEO Audit reverses only the fix and keeps every edit made afterwards.
* Fix: redirects and the 404 Monitor work with addresses that contain spaces or special characters.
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

Older versions are listed in the file changelog.txt.

== Upgrade Notice ==

= 1.7.1 =
Makes it easier to tidy up the 404 Monitor, and updates are safer on slow servers.

= 1.7.0 =
Closes two security gaps and makes all screens easier to understand. Please update.
