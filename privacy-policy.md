# Privacy Policy: VSA Smart SEO Suite

_Last updated: 25 December 2026_

VSA Smart SEO Suite is a WordPress plugin developed by Prof. Dattaraj S. Vidyasagar & Prof. Yash D. Vidyasagar for Vidyasagar Academy.

## Summary

The plugin does not track your visitors, does not phone home, and does not send any data to Vidyasagar Academy. All settings and data stay in your own WordPress database.

## Data stored on your website

- Plugin settings, SEO titles, descriptions, keywords, redirects and link data.
- A log of missing pages (404 errors) to help you fix broken links: the path, how often and when it was requested, and the referring page and browser name (user agent) of the last request. It holds no IP addresses and no names. Entries are deleted automatically after 30 days, or the number of days you choose. You can switch the 404 Monitor off.
- API keys that you enter yourself, stored in a separate option that WordPress does not load on every page. They are never shown on public pages.

This data stays in your database when you delete the plugin, so that you can install it again. To remove everything with the plugin, tick "Remove All Data" under General Settings before you delete it.

## Visitors

The plugin sets no cookies.

If you switch on **Website Statistics**, a small script on each page reports the page address, the referring website and whether the page was a 404 to your own server. The plugin stores only daily totals (for example "120 views of /about/ on 1 June"). To count unique visitors it keeps a one-way hash of the IP address and browser, made with a secret that changes every day. These hashes are deleted after two days and cannot be turned back into an IP address. Nothing is sent to any other company. Bots are ignored, and you can choose to ignore logged-in users and browsers that send "Do Not Track".

## Optional external services (opt-in)

Nothing is sent to an external service unless you enable and configure the feature:

| Service | When it is used | What is sent |
| --- | --- | --- |
| IndexNow (`api.indexnow.org`) | Instant Indexing is on, and you press "Send to IndexNow", or have ticked "Automatic" and a post or page is published or changed | The domain of your site, the page addresses, your IndexNow key and the address of the key file |
| Google Gemini API (`generativelanguage.googleapis.com`) | Content AI is on, you have saved your own key, and you press one of its buttons in the editor or "Test the Saved Key" | Your key, the post title, the focus keyword and the first 800 characters of the post |
| OpenAI API (`api.openai.com`) | The same, with OpenAI chosen as the provider | The same as above |

Google and OpenAI are asked not to store these requests. Each provider handles the data under its own terms:

- IndexNow: [terms, including privacy](https://www.indexnow.org/terms)
- Google Gemini API: [terms](https://ai.google.dev/gemini-api/terms), [privacy policy](https://policies.google.com/privacy)
- OpenAI API: [terms](https://openai.com/policies/services-agreement/), [privacy policy](https://openai.com/policies/privacy-policy/)

With a free Gemini key, Google may use what is sent to improve its products. Do not use it for confidential texts.

## Your responsibility as a site owner

If you use the optional services above, mention them in your own site's privacy policy where required by law.

## Contact

Vidyasagar Academy: softinquiry@vsa.edu.in, https://vsa.edu.in/software/
