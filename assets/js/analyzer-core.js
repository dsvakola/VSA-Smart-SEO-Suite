(function (window) {
	'use strict';

	const POWER_WORDS = [
		'free', 'best', 'complete', 'guide', 'ultimate', 'proven', 'easy',
		'smart', 'fast', 'top', 'essential', 'step', 'tips', 'secret',
		'powerful', 'simple', 'effective', 'checklist', 'review', 'tutorial'
	];

	// Unlike "\w", this also covers letters outside ASCII.
	const WORD_CHAR = /[\p{L}\p{N}_]/u;
	// "[contact-form-7]", "[gallery ids="1"]" and "[/caption]", but not "[Solved]".
	const SHORTCODE = /\[\/?[a-z][a-z0-9]*[_-][^\]]*\]|\[[a-z]\w*\s[^\]]*=[^\]]*\]|\[\/[a-z]\w*\]/gi;
	// Stands for "%sep%" until empty variables are known, so that no separator is left dangling.
	const SEP_MARK = '\u001F';

	/* Text helpers ------------------------------------------------------------------------------ */

	// Parsing gives an inert document: images are not fetched and handlers never run.
	function parse(html) {
		return new DOMParser().parseFromString(String(html || ''), 'text/html').body;
	}

	function stripHtml(html) {
		if (!html) {
			return '';
		}
		// A paragraph, list item or line break ends a word: "<li>One</li><li>Two</li>" is "One Two".
		const spaced = String(html).replace(/<(?:\/(?:p|div|li|h[1-6]|td|th|tr|blockquote|pre|figcaption|dt|dd)|br|hr)\b/gi, ' $&');
		const body = parse(spaced);
		body.querySelectorAll('script, style').forEach(function (node) { node.remove(); });
		return (body.textContent || '').replace(SHORTCODE, ' ').replace(/\s+/g, ' ').trim();
	}

	// Text for a description. Captions are left out, and an address on a line of its own becomes an embedded video.
	function summaryText(html) {
		return stripHtml(String(html || '').replace(/\[caption\b[\s\S]*?\[\/caption\]/gi, '').replace(/^\s*(?:<p>)?\s*https?:\/\/\S+\s*$/gim, ''));
	}

	// A title may hold tags and entities such as "&amp;".
	function plainTitle(title) {
		return (parse(title).textContent || '').trim();
	}

	// Number of characters as a reader counts them, also for emoji.
	function textLength(text) {
		return Array.from(String(text || '')).length;
	}

	// Same rules as Variables::shorten() in PHP: the text ends at the end of a word.
	function shorten(text, limit) {
		const chars = Array.from(text);
		if (chars.length <= limit) {
			return text;
		}
		let cut = chars.slice(0, limit - 3).join('');
		if (chars[limit - 3] !== ' ') {
			const words = cut.replace(/ [^ ]*$/, '');
			cut = textLength(words) >= limit / 2 ? words : cut;
		}
		return cut.replace(/[ ,;:-]+$/, '') + '...';
	}

	// Makes texts comparable: "Newton’s" and "newton's" are the same word.
	function normalize(text) {
		return String(text || '')
			.normalize('NFC')
			.toLowerCase()
			.replace(/[\u2018\u2019\u02BC]/g, "'")
			.replace(/[\u201C\u201D]/g, '"')
			.replace(/[\u2013\u2014]/g, '-')
			.replace(/\s+/g, ' ')
			.trim();
	}

	function decodeSlug(slug) {
		try {
			return decodeURIComponent(String(slug || ''));
		} catch (e) {
			return String(slug || '');
		}
	}

	// The words of a text the way WordPress writes them in an address, with spaces between them.
	function slugWords(text) {
		return normalize(text)
			.normalize('NFD').replace(/[\u0300-\u036f]/g, '').normalize('NFC')
			.replace(/['"]/g, '')
			.replace(/[^\p{L}\p{N}]+/gu, ' ')
			.trim();
	}

	/* Finding a keyword ------------------------------------------------------------------------- */

	function joinsWord(edge, neighbour) {
		return Boolean(edge && neighbour) && WORD_CHAR.test(edge) && WORD_CHAR.test(neighbour);
	}

	// Position of a phrase as whole words, or -1: "art" is not found in "start". Both texts are normalized.
	function findPhrase(text, phrase, from) {
		if (!text || !phrase) {
			return -1;
		}
		const letters = Array.from(phrase);
		let at = text.indexOf(phrase, from || 0);
		while (at !== -1) {
			const end = at + phrase.length;
			const before = Array.from(text.slice(Math.max(0, at - 2), at)).pop();
			const after = Array.from(text.slice(end, end + 2))[0];
			if (!joinsWord(letters[0], before) && !joinsWord(letters[letters.length - 1], after)) {
				return at;
			}
			at = text.indexOf(phrase, at + 1);
		}
		return -1;
	}

	function hasPhrase(text, phrase) {
		return findPhrase(normalize(text), normalize(phrase)) !== -1;
	}

	function countOccurrences(text, phrase) {
		const haystack = normalize(text);
		const needle = normalize(phrase);
		let count = 0;
		let at = findPhrase(haystack, needle);
		while (at !== -1) {
			count++;
			at = findPhrase(haystack, needle, at + needle.length);
		}
		return count;
	}

	/* Variables --------------------------------------------------------------------------------- */

	/**
	 * Replaces %variables% with the same rules as Variables::replace() in PHP.
	 *
	 * ctx: separator, siteName, siteDesc, postTitle, content and excerpt come from the page; ctx.variables holds
	 * values that only the server knows, such as %category%.
	 */
	function resolveVariables(template, ctx) {
		if (!template) {
			return '';
		}
		const c = ctx || {};
		const values = Object.assign({
			'%title%': plainTitle(c.postTitle),
			'%sitename%': c.siteName || '',
			'%sitedesc%': c.siteDesc || '',
			'%currentyear%': String(new Date().getFullYear()),
			'%category%': '',
			'%tag%': '',
			'%author%': '',
			'%date%': '',
			'%modified%': '',
			'%page%': '',
			'%searchphrase%': '',
			'%filename%': ''
		}, c.variables || {}, { '%sep%': SEP_MARK });

		return String(template)
			.replace(/%[a-z]+%/g, function (tag) {
				if (tag === '%excerpt%' && values[tag] === undefined) {
					values[tag] = shorten(summaryText(c.excerpt) || summaryText(c.content), 160);
				}
				return values[tag] === undefined ? tag : values[tag];
			})
			.replace(/\s+/g, ' ')
			.replace(/\u001F(?: ?\u001F)+/g, SEP_MARK)
			.replace(/^[ \u001F]+|[ \u001F]+$/g, '')
			.replace(/\u001F/g, function () { return c.separator || '-'; })
			.trim();
	}

	/* Measuring --------------------------------------------------------------------------------- */

	function countSyllables(word) {
		const w = word.toLowerCase().replace(/[^a-z]/g, '');
		if (!w) {
			return 0;
		}
		if (w.length <= 3) {
			return 1;
		}
		const cleaned = w.replace(/(?:[^laeiouy]es|ed|[^laeiouy]e)$/, '').replace(/^y/, '');
		const groups = cleaned.match(/[aeiouy]{1,2}/g);
		return groups ? Math.max(1, groups.length) : 1;
	}

	// Flesch reading ease: 0 (very hard) to 100 (very easy).
	function measureReadability(plain, words) {
		const sentences = plain.split(/[.!?…]+(?=\s|$)/).filter(function (s) { return s.trim() !== ''; });
		const perSentence = words.length / Math.max(1, sentences.length);
		const syllables = words.slice(0, 400).reduce(function (sum, w) { return sum + countSyllables(w); }, 0);
		const flesch = words.length
			? Math.max(0, Math.min(100, Math.round(206.835 - (1.015 * perSentence) - (84.6 * (syllables / Math.min(words.length, 400))))))
			: 0;
		return { flesch: flesch, perSentence: perSentence };
	}

	function hostOf(url) {
		return url.hostname.replace(/^www\./, '');
	}

	function parseDomMetrics(html, siteUrl) {
		const body = parse(html);
		const base = siteUrl || window.location.origin;
		const metrics = {
			headings: Array.from(body.querySelectorAll('h2, h3'), function (h) { return (h.textContent || '').trim(); }),
			alts: Array.from(body.querySelectorAll('img'), function (img) { return (img.getAttribute('alt') || '').trim(); }),
			mediaCount: 0,
			internalLinks: 0,
			externalLinks: 0,
			longParagraphs: 0
		};
		metrics.imageCount = metrics.alts.length;
		metrics.mediaCount = metrics.imageCount + body.querySelectorAll('video, iframe[src*="youtu"], iframe[src*="vimeo"], .wp-block-embed.is-type-video').length;

		body.querySelectorAll('a[href]').forEach(function (a) {
			const href = a.getAttribute('href').trim();
			if (!href || href.charAt(0) === '#') {
				return;
			}
			let url;
			try {
				url = new URL(href, base);
			} catch (e) {
				return;
			}
			// E-mail and telephone links lead to no page.
			if (url.protocol === 'http:' || url.protocol === 'https:') {
				metrics[hostOf(url) === hostOf(new URL(base)) ? 'internalLinks' : 'externalLinks']++;
			}
		});

		body.querySelectorAll('p').forEach(function (p) {
			if ((p.textContent || '').trim().split(/\s+/).length > 150) {
				metrics.longParagraphs++;
			}
		});
		return metrics;
	}

	/* Analysis ---------------------------------------------------------------------------------- */

	function analyze(input) {
		const primaryKw = (input.primaryKeyword || '').trim();
		const secondaryKws = Array.isArray(input.secondaryKeywords) ? input.secondaryKeywords.filter(Boolean) : [];
		const isPillar = Boolean(input.isPillar);
		const rawPostTitle = ((input.varContext && input.varContext.postTitle) || '').trim();
		const customSeoTitle = (input.seoTitle || '').trim();
		const hasTitleInput = Boolean(rawPostTitle || customSeoTitle);
		const resolvedTitle = resolveVariables(input.seoTitle || input.defaultTitleTemplate || '%title% %sep% %sitename%', input.varContext);
		const resolvedDesc = resolveVariables(input.seoDescription || input.defaultDescTemplate || '%excerpt%', input.varContext);
		const titleLength = textLength(resolvedTitle);
		const plain = stripHtml(input.contentHtml || '');
		const words = plain ? plain.split(/\s+/).filter(Boolean) : [];
		const wordCount = words.length;
		const dom = parseDomMetrics(input.contentHtml || '', input.siteUrl || '');
		const readability = measureReadability(plain, words);

		const firstTenPercent = words.slice(0, Math.max(20, Math.ceil(wordCount * 0.1))).join(' ');
		const kwOccurrences = primaryKw ? countOccurrences(plain, primaryKw) : 0;
		const density = wordCount > 0 && primaryKw ? Number(((kwOccurrences / wordCount) * 100).toFixed(2)) : 0;

		const targetWordMin = isPillar ? 1500 : 600;
		const checks = {
			basic: [],
			additional: [],
			titleReadability: [],
			contentReadability: []
		};

		// Basic SEO Checks
		if (!primaryKw) {
			checks.basic.push({ id: 'kw_set', status: 'fail', weight: 15, text: 'Add a focus keyword. The other keyword checks start then.' });
		} else {
			const inTitle = hasPhrase(resolvedTitle, primaryKw);
			checks.basic.push({
				id: 'kw_title',
				status: inTitle ? 'pass' : 'fail',
				weight: 10,
				text: inTitle ? 'The focus keyword is in the SEO title.' : 'Put the focus keyword in the SEO title.'
			});

			const inDesc = hasPhrase(resolvedDesc, primaryKw);
			checks.basic.push({
				id: 'kw_desc',
				status: inDesc ? 'pass' : 'fail',
				weight: 8,
				text: inDesc ? 'The focus keyword is in the description.' : 'Put the focus keyword in the description.'
			});

			const inSlug = findPhrase(slugWords(decodeSlug(input.slug)), slugWords(primaryKw)) !== -1;
			checks.basic.push({
				id: 'kw_slug',
				status: inSlug ? 'pass' : 'warn',
				weight: 6,
				text: inSlug ? 'The focus keyword is in the address of the page.' : 'The focus keyword is not in the address of the page (slug). If the page is already published, leave the address as it is.'
			});

			const inIntro = hasPhrase(firstTenPercent, primaryKw);
			checks.basic.push({
				id: 'kw_intro',
				status: inIntro ? 'pass' : 'fail',
				weight: 8,
				text: inIntro ? 'The focus keyword is at the beginning of the text.' : 'Use the focus keyword in the first sentences.'
			});

			checks.basic.push({
				id: 'kw_body',
				status: kwOccurrences > 0 ? 'pass' : 'fail',
				weight: 8,
				text: kwOccurrences > 0 ? 'The focus keyword is in the text ' + (kwOccurrences === 1 ? 'once.' : kwOccurrences + ' times.') : 'Use the focus keyword in the text.'
			});
		}

		checks.basic.push({
			id: 'content_len',
			status: wordCount >= targetWordMin ? 'pass' : (wordCount >= Math.round(targetWordMin * 0.5) ? 'warn' : 'fail'),
			weight: 10,
			text: wordCount >= targetWordMin
				? 'The text is long enough: ' + wordCount + ' words.'
				: 'The text has ' + (wordCount === 1 ? '1 word' : wordCount + ' words') + '. Aim for at least ' + targetWordMin + (isPillar ? ', because it is pillar content.' : '.')
		});

		// Additional SEO Checks
		if (primaryKw) {
			const inHeading = dom.headings.some(function (h) { return hasPhrase(h, primaryKw); });
			checks.additional.push({
				id: 'kw_heading',
				status: inHeading ? 'pass' : 'warn',
				weight: 6,
				text: inHeading ? 'The focus keyword is in a subheading.' : 'Use the focus keyword in a subheading (Heading 2 or 3).'
			});

			const inAlt = dom.alts.some(function (a) { return hasPhrase(a, primaryKw); });
			checks.additional.push({
				id: 'kw_alt',
				status: inAlt ? 'pass' : (dom.imageCount > 0 ? 'warn' : 'fail'),
				weight: 5,
				text: inAlt ? 'The alternative text of an image contains the focus keyword.' : 'Add an image that shows the focus keyword, and use the keyword in its alternative text.'
			});

			const densityOk = density >= 0.5 && density <= 2.5;
			checks.additional.push({
				id: 'kw_density',
				status: densityOk ? 'pass' : (density > 0 ? 'warn' : 'fail'),
				weight: 6,
				text: 'The focus keyword makes up ' + density + '% of the words (good: 0.5% to 2.5%).' + (densityOk ? '' : (density > 2.5 ? ' Use it less often.' : ' Use it a little more often.'))
			});
		}

		checks.additional.push({
			id: 'ext_links',
			status: dom.externalLinks > 0 ? 'pass' : 'warn',
			weight: 5,
			text: dom.externalLinks > 0 ? 'Links to other sites: ' + dom.externalLinks + '.' : 'Add a link to a helpful page on another site.'
		});

		checks.additional.push({
			id: 'int_links',
			status: dom.internalLinks > 0 ? 'pass' : 'fail',
			weight: 6,
			text: dom.internalLinks > 0 ? 'Links to other pages of this site: ' + dom.internalLinks + '.' : 'Add a link to a related page of this site.'
		});

		if (secondaryKws.length > 0) {
			const matchedSec = secondaryKws.filter(function (sk) { return hasPhrase(plain, sk); }).length;
			checks.additional.push({
				id: 'sec_kws',
				status: matchedSec === secondaryKws.length ? 'pass' : (matchedSec > 0 ? 'warn' : 'fail'),
				weight: 5,
				text: 'Further keywords that are in the text: ' + matchedSec + ' of ' + secondaryKws.length + '.'
			});
		}

		// Title Readability Checks
		if (primaryKw) {
			const pos = findPhrase(normalize(resolvedTitle), normalize(primaryKw));
			const nearStart = pos !== -1 && pos <= Math.max(15, Math.floor(resolvedTitle.length * 0.5));
			checks.titleReadability.push({
				id: 'title_kw_pos',
				status: nearStart ? 'pass' : 'warn',
				weight: 5,
				text: nearStart ? 'The focus keyword is near the start of the SEO title.' : 'Put the focus keyword near the start of the SEO title.'
			});
		}

		const hasNumberOrPower = hasTitleInput && (/\d/.test(resolvedTitle) || POWER_WORDS.some(function (pw) {
			return hasPhrase(resolvedTitle, pw) || hasPhrase(resolvedTitle, pw + 's');
		}));
		checks.titleReadability.push({
			id: 'title_power',
			status: hasNumberOrPower ? 'pass' : (hasTitleInput ? 'warn' : 'fail'),
			weight: 4,
			text: hasNumberOrPower ? 'The SEO title has a number or a strong word.' : (hasTitleInput ? 'A number or a strong word such as "guide", "best" or "easy" can bring more clicks.' : 'Write a title first.')
		});

		const titleLenOk = hasTitleInput && titleLength >= 30 && titleLength <= 60;
		checks.titleReadability.push({
			id: 'title_len',
			status: titleLenOk ? 'pass' : (hasTitleInput ? 'warn' : 'fail'),
			weight: 5,
			text: hasTitleInput ? 'The SEO title has ' + titleLength + ' characters (good: 30 to 60).' : 'Write a title. 30 to 60 characters are good.'
		});

		// Content Readability Checks
		checks.contentReadability.push({
			id: 'headings_present',
			status: dom.headings.length >= 2 ? 'pass' : (dom.headings.length === 1 ? 'warn' : 'fail'),
			weight: 5,
			text: dom.headings.length >= 2 ? 'The text has ' + dom.headings.length + ' subheadings.' : 'Divide the text with at least two subheadings (Heading 2 or 3).'
		});

		checks.contentReadability.push({
			id: 'short_paras',
			status: wordCount === 0 ? 'fail' : (dom.longParagraphs === 0 ? 'pass' : 'warn'),
			weight: 4,
			text: wordCount === 0 ? 'Write some text first.' : (dom.longParagraphs === 0 ? 'The paragraphs are short enough.' : 'Paragraphs with more than 150 words: ' + dom.longParagraphs + '. Split them.')
		});

		checks.contentReadability.push({
			id: 'media_present',
			status: dom.mediaCount > 0 ? 'pass' : 'warn',
			weight: 4,
			text: dom.mediaCount > 0 ? 'Images and videos: ' + dom.mediaCount + '.' : 'Add an image or a video.'
		});

		checks.contentReadability.push({
			id: 'reading_ease',
			status: readability.flesch >= 50 ? 'pass' : (wordCount > 0 ? 'warn' : 'fail'),
			weight: 4,
			text: wordCount === 0
				? 'Write some text first.'
				: 'The text is ' + (readability.flesch >= 50 ? 'easy to read' : 'hard to read') + ': ' + readability.flesch + ' of 100 points, with ' + Math.round(readability.perSentence) + ' words per sentence.' + (readability.flesch >= 50 ? '' : ' Use shorter sentences and simpler words.')
		});

		// Calculate weighted SEO score (0-100)
		let earned = 0;
		let totalWeight = 0;
		Object.keys(checks).forEach(function (groupKey) {
			checks[groupKey].forEach(function (item) {
				totalWeight += item.weight;
				if (item.status === 'pass') {
					earned += item.weight;
				} else if (item.status === 'warn') {
					earned += item.weight * 0.5;
				}
			});
		});

		const isCompletelyEmpty = !primaryKw && wordCount === 0 && !hasTitleInput;
		const seoScore = isCompletelyEmpty ? 0 : (totalWeight > 0 ? Math.min(100, Math.round((earned / totalWeight) * 100)) : 0);

		// Local Content Insights Score (structural depth, independent of focus keyword)
		let insights = 0;
		if (wordCount >= 300) insights += 15;
		if (wordCount >= 800) insights += 15;
		if (dom.headings.length >= 2) insights += 15;
		if (dom.mediaCount >= 1) insights += 15;
		if (dom.internalLinks >= 1) insights += 10;
		if (dom.externalLinks >= 1) insights += 10;
		if (dom.longParagraphs === 0 && wordCount > 0) insights += 10;
		if (readability.flesch >= 50) insights += 10;

		return {
			seoScore: seoScore,
			insightsScore: Math.min(100, insights),
			status: isCompletelyEmpty ? 'none' : (seoScore >= 81 ? 'good' : (seoScore >= 51 ? 'ok' : 'poor')),
			resolvedTitle: resolvedTitle,
			resolvedDesc: resolvedDesc,
			checks: checks,
			stats: {
				wordCount: wordCount,
				density: density,
				internalLinks: dom.internalLinks,
				externalLinks: dom.externalLinks
			}
		};
	}

	window.VsaSeoAnalyzer = {
		analyze: analyze,
		resolveVariables: resolveVariables,
		stripHtml: stripHtml,
		textLength: textLength,
		decodeSlug: decodeSlug
	};
})(window);
