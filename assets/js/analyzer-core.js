(function (window) {
	'use strict';

	const POWER_WORDS = [
		'free', 'best', 'complete', 'guide', 'ultimate', 'proven', 'easy',
		'smart', 'fast', 'top', 'essential', 'step', 'tips', 'secret',
		'powerful', 'simple', 'effective', 'checklist', 'review', 'tutorial'
	];

	function stripHtml(html) {
		if (!html) {
			return '';
		}
		// DOMParser builds an inert document: images are not fetched and handlers never run.
		const doc = new DOMParser().parseFromString(String(html), 'text/html');
		return ((doc.body && doc.body.textContent) || '').replace(/\s+/g, ' ').trim();
	}

	function escapeRegex(str) {
		return str.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
	}

	function countOccurrences(haystack, needle) {
		if (!haystack || !needle) {
			return 0;
		}
		const regex = new RegExp('\\b' + escapeRegex(needle.toLowerCase()) + '\\b', 'g');
		const matches = haystack.toLowerCase().match(regex);
		return matches ? matches.length : 0;
	}

	function resolveVariables(template, ctx) {
		if (!template) {
			return '';
		}
		const sep = (ctx && ctx.separator) || '-';
		const siteName = (ctx && ctx.siteName) || '';
		const siteDesc = (ctx && ctx.siteDesc) || '';
		const postTitle = (ctx && ctx.postTitle) || '';
		const plain = stripHtml((ctx && ctx.content) || '');
		const excerpt = (ctx && ctx.excerpt) || (plain.length > 160 ? plain.slice(0, 157) + '...' : plain);
		const category = (ctx && ctx.category) || '';
		const author = (ctx && ctx.author) || '';
		const year = String(new Date().getFullYear());

		return String(template)
			.replace(/%title%/g, postTitle)
			.replace(/%sep%/g, sep)
			.replace(/%sitename%/g, siteName)
			.replace(/%sitedesc%/g, siteDesc)
			.replace(/%excerpt%/g, excerpt)
			.replace(/%category%/g, category)
			.replace(/%author%/g, author)
			.replace(/%currentyear%/g, year)
			.replace(/%page%/g, '')
			.replace(/\s+/g, ' ')
			.trim();
	}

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

	function parseDomMetrics(html, siteUrl) {
		const wrapper = new DOMParser().parseFromString(String(html || ''), 'text/html').body;

		const h2h3 = wrapper.querySelectorAll('h2, h3');
		const headings = [];
		h2h3.forEach(function (el) {
			headings.push((el.textContent || '').trim());
		});

		const images = wrapper.querySelectorAll('img');
		const alts = [];
		images.forEach(function (img) {
			alts.push((img.getAttribute('alt') || '').trim());
		});

		const videos = wrapper.querySelectorAll('video, iframe[src*="youtube"], iframe[src*="vimeo"]');
		const links = wrapper.querySelectorAll('a[href]');
		let internalLinks = 0;
		let externalLinks = 0;

		let siteHost = '';
		try {
			siteHost = siteUrl ? new URL(siteUrl).hostname.replace(/^www\./, '') : window.location.hostname.replace(/^www\./, '');
		} catch (e) {
			siteHost = '';
		}

		links.forEach(function (a) {
			const href = (a.getAttribute('href') || '').trim();
			if (!href || href.indexOf('#') === 0 || href.indexOf('javascript:') === 0) {
				return;
			}
			if (href.indexOf('/') === 0) {
				internalLinks++;
				return;
			}
			try {
				const linkHost = new URL(href, window.location.origin).hostname.replace(/^www\./, '');
				if (siteHost && linkHost === siteHost) {
					internalLinks++;
				} else {
					externalLinks++;
				}
			} catch (e2) {
				internalLinks++;
			}
		});

		const paragraphs = wrapper.querySelectorAll('p');
		let longParagraphs = 0;
		paragraphs.forEach(function (p) {
			const words = (p.textContent || '').trim().split(/\s+/).filter(Boolean).length;
			if (words > 150) {
				longParagraphs++;
			}
		});

		return {
			headings: headings,
			imageCount: images.length,
			mediaCount: images.length + videos.length,
			alts: alts,
			internalLinks: internalLinks,
			externalLinks: externalLinks,
			longParagraphs: longParagraphs
		};
	}

	function analyze(input) {
		const primaryKw = (input.primaryKeyword || '').trim();
		const secondaryKws = Array.isArray(input.secondaryKeywords) ? input.secondaryKeywords.filter(Boolean) : [];
		const isPillar = Boolean(input.isPillar);
		const rawPostTitle = ((input.varContext && input.varContext.postTitle) || '').trim();
		const customSeoTitle = (input.seoTitle || '').trim();
		const hasTitleInput = Boolean(rawPostTitle || customSeoTitle);
		const resolvedTitle = resolveVariables(input.seoTitle || input.defaultTitleTemplate || '%title% %sep% %sitename%', input.varContext);
		const resolvedDesc = resolveVariables(input.seoDescription || input.defaultDescTemplate || '%excerpt%', input.varContext);
		const slug = (input.slug || '').toLowerCase();
		const plain = stripHtml(input.contentHtml || '');
		const words = plain ? plain.split(/\s+/).filter(Boolean) : [];
		const wordCount = words.length;
		const dom = parseDomMetrics(input.contentHtml || '', input.siteUrl || '');

		const kwLower = primaryKw.toLowerCase();
		const firstTenPercent = words.slice(0, Math.max(20, Math.ceil(wordCount * 0.1))).join(' ').toLowerCase();
		const kwOccurrences = primaryKw ? countOccurrences(plain, primaryKw) : 0;
		const density = wordCount > 0 && primaryKw ? Number(((kwOccurrences / wordCount) * 100).toFixed(2)) : 0;

		const sentences = plain ? plain.split(/[.!?]+/).map(function (s) { return s.trim(); }).filter(Boolean) : [];
		const avgSentenceWords = sentences.length > 0 ? wordCount / sentences.length : wordCount;
		let totalSyllables = 0;
		words.slice(0, 400).forEach(function (w) {
			totalSyllables += countSyllables(w);
		});
		const sampleWords = Math.min(words.length, 400) || 1;
		const flesch = wordCount > 0
			? Math.max(0, Math.min(100, Math.round(206.835 - (1.015 * avgSentenceWords) - (84.6 * (totalSyllables / sampleWords)))))
			: 0;

		const targetWordMin = isPillar ? 1500 : 600;
		const checks = {
			basic: [],
			additional: [],
			titleReadability: [],
			contentReadability: []
		};

		// Basic SEO Checks
		if (!primaryKw) {
			checks.basic.push({ id: 'kw_set', status: 'fail', weight: 15, text: 'Set a Primary Focus Keyword to run keyword optimization checks.' });
		} else {
			const inTitle = resolvedTitle.toLowerCase().indexOf(kwLower) !== -1;
			checks.basic.push({
				id: 'kw_title',
				status: inTitle ? 'pass' : 'fail',
				weight: 10,
				text: inTitle ? 'Focus keyword appears in the SEO Title.' : 'Add your focus keyword to the SEO Title.'
			});

			const inDesc = resolvedDesc.toLowerCase().indexOf(kwLower) !== -1;
			checks.basic.push({
				id: 'kw_desc',
				status: inDesc ? 'pass' : 'fail',
				weight: 8,
				text: inDesc ? 'Focus keyword appears in the Meta Description.' : 'Include your focus keyword in the Meta Description.'
			});

			const slugNorm = slug.replace(/[-_]/g, ' ');
			const inSlug = slugNorm.indexOf(kwLower) !== -1 || slug.indexOf(kwLower.replace(/\s+/g, '-')) !== -1;
			checks.basic.push({
				id: 'kw_slug',
				status: inSlug ? 'pass' : 'warn',
				weight: 6,
				text: inSlug ? 'Focus keyword is present in the URL slug.' : 'Include your focus keyword in the URL slug.'
			});

			const inIntro = firstTenPercent.indexOf(kwLower) !== -1;
			checks.basic.push({
				id: 'kw_intro',
				status: inIntro ? 'pass' : 'fail',
				weight: 8,
				text: inIntro ? 'Focus keyword appears in the opening 10% of your content.' : 'Use your focus keyword near the start of the content.'
			});

			checks.basic.push({
				id: 'kw_body',
				status: kwOccurrences > 0 ? 'pass' : 'fail',
				weight: 8,
				text: kwOccurrences > 0 ? 'Focus keyword appears in the body content (' + kwOccurrences + ' times).' : 'Add your focus keyword naturally inside the content.'
			});
		}

		checks.basic.push({
			id: 'content_len',
			status: wordCount >= targetWordMin ? 'pass' : (wordCount >= Math.round(targetWordMin * 0.5) ? 'warn' : 'fail'),
			weight: 10,
			text: wordCount >= targetWordMin
				? 'Content length is ' + wordCount + ' words (meets ' + targetWordMin + '+ ' + (isPillar ? 'Pillar ' : '') + 'benchmark).'
				: 'Content is ' + wordCount + ' words. Aim for at least ' + targetWordMin + ' words' + (isPillar ? ' for Pillar Content.' : '.')
		});

		// Additional SEO Checks
		if (primaryKw) {
			const inHeading = dom.headings.some(function (h) { return h.toLowerCase().indexOf(kwLower) !== -1; });
			checks.additional.push({
				id: 'kw_heading',
				status: inHeading ? 'pass' : 'warn',
				weight: 6,
				text: inHeading ? 'Focus keyword appears in H2/H3 subheading(s).' : 'Use your focus keyword in at least one H2 or H3 subheading.'
			});

			const inAlt = dom.alts.some(function (a) { return a.toLowerCase().indexOf(kwLower) !== -1; });
			checks.additional.push({
				id: 'kw_alt',
				status: inAlt ? 'pass' : (dom.imageCount > 0 ? 'warn' : 'fail'),
				weight: 5,
				text: inAlt ? 'At least one image alt attribute contains the focus keyword.' : 'Add an image with the focus keyword in its alt text.'
			});

			const densityOk = density >= 0.5 && density <= 2.5;
			checks.additional.push({
				id: 'kw_density',
				status: densityOk ? 'pass' : (density > 0 ? 'warn' : 'fail'),
				weight: 6,
				text: 'Keyword density is ' + density + '% (ideal range: 0.5% to 2.5%).'
			});
		}

		checks.additional.push({
			id: 'ext_links',
			status: dom.externalLinks > 0 ? 'pass' : 'warn',
			weight: 5,
			text: dom.externalLinks > 0 ? 'Content links out to ' + dom.externalLinks + ' external resource(s).' : 'Add at least 1 relevant external reference link.'
		});

		checks.additional.push({
			id: 'int_links',
			status: dom.internalLinks > 0 ? 'pass' : 'fail',
			weight: 6,
			text: dom.internalLinks > 0 ? 'Content includes ' + dom.internalLinks + ' internal link(s).' : 'Add internal links to related pages on your site.'
		});

		if (secondaryKws.length > 0) {
			const matchedSec = secondaryKws.filter(function (sk) {
				return countOccurrences(plain, sk) > 0;
			}).length;
			checks.additional.push({
				id: 'sec_kws',
				status: matchedSec === secondaryKws.length ? 'pass' : (matchedSec > 0 ? 'warn' : 'fail'),
				weight: 5,
				text: 'Secondary keywords used in content: ' + matchedSec + ' of ' + secondaryKws.length + '.'
			});
		}

		// Title Readability Checks
		if (primaryKw) {
			const pos = resolvedTitle.toLowerCase().indexOf(kwLower);
			const nearStart = pos !== -1 && pos <= Math.max(15, Math.floor(resolvedTitle.length * 0.5));
			checks.titleReadability.push({
				id: 'title_kw_pos',
				status: nearStart ? 'pass' : 'warn',
				weight: 5,
				text: nearStart ? 'Focus keyword is positioned near the start of the SEO Title.' : 'Move the focus keyword closer to the beginning of the SEO Title.'
			});
		}

		const hasNumberOrPower = hasTitleInput && (/\d/.test(resolvedTitle) || POWER_WORDS.some(function (pw) {
			return resolvedTitle.toLowerCase().indexOf(pw) !== -1;
		}));
		checks.titleReadability.push({
			id: 'title_power',
			status: hasNumberOrPower ? 'pass' : (hasTitleInput ? 'warn' : 'fail'),
			weight: 4,
			text: hasNumberOrPower ? 'SEO Title uses a number or engaging power word.' : (hasTitleInput ? 'Consider adding a number or compelling word to boost CTR.' : 'Add a post title to evaluate title readability.')
		});

		const titleLenOk = hasTitleInput && resolvedTitle.length >= 30 && resolvedTitle.length <= 60;
		checks.titleReadability.push({
			id: 'title_len',
			status: titleLenOk ? 'pass' : (hasTitleInput ? 'warn' : 'fail'),
			weight: 5,
			text: hasTitleInput ? ('SEO Title length is ' + resolvedTitle.length + ' characters (recommended: 30–60).') : 'Add a post title (recommended: 30–60 characters).'
		});

		// Content Readability Checks
		checks.contentReadability.push({
			id: 'headings_present',
			status: dom.headings.length >= 2 ? 'pass' : (dom.headings.length === 1 ? 'warn' : 'fail'),
			weight: 5,
			text: dom.headings.length >= 2 ? 'Well-structured with ' + dom.headings.length + ' subheadings.' : 'Break content into sections using H2 and H3 subheadings.'
		});

		checks.contentReadability.push({
			id: 'short_paras',
			status: wordCount === 0 ? 'fail' : (dom.longParagraphs === 0 ? 'pass' : 'warn'),
			weight: 4,
			text: wordCount === 0 ? 'Add content to check paragraph length.' : (dom.longParagraphs === 0 ? 'Paragraphs are concise and scannable.' : dom.longParagraphs + ' paragraph(s) exceed 150 words. Split long blocks.')
		});

		checks.contentReadability.push({
			id: 'media_present',
			status: dom.mediaCount > 0 ? 'pass' : 'warn',
			weight: 4,
			text: dom.mediaCount > 0 ? 'Content includes ' + dom.mediaCount + ' image/video element(s).' : 'Add images or videos to improve engagement.'
		});

		checks.contentReadability.push({
			id: 'reading_ease',
			status: flesch >= 50 ? 'pass' : (wordCount > 0 ? 'warn' : 'fail'),
			weight: 4,
			text: wordCount > 0 ? 'Readability Ease score: ' + flesch + '/100 (avg ' + avgSentenceWords.toFixed(1) + ' words/sentence).' : 'Add content to calculate readability ease.'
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
		if (flesch >= 50) insights += 10;

		return {
			seoScore: seoScore,
			insightsScore: Math.min(100, insights),
			status: seoScore >= 81 ? 'good' : (seoScore >= 51 ? 'ok' : 'poor'),
			resolvedTitle: resolvedTitle,
			resolvedDesc: resolvedDesc,
			checks: checks,
			stats: {
				wordCount: wordCount,
				readingTime: Math.max(1, Math.ceil(wordCount / 200)),
				density: density,
				flesch: flesch,
				internalLinks: dom.internalLinks,
				externalLinks: dom.externalLinks,
				imageCount: dom.imageCount,
				headingCount: dom.headings.length
			}
		};
	}

	window.VsaSeoAnalyzer = {
		analyze: analyze,
		resolveVariables: resolveVariables,
		stripHtml: stripHtml
	};
})(window);
