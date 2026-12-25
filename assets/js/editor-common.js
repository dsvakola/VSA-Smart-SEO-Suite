/**
 * Words, choices and requests that the block editor sidebar and the classic editor box share.
 */
(function (window) {
	'use strict';

	const { request } = window.VsaSeoCommon;
	const { analyze, decodeSlug, stripHtml } = window.VsaSeoAnalyzer;
	const cfg = window.vsaSeoEditorData;

	const TEXT = {
		editSearch: 'Edit Title & Description',
		noDescription: 'There is no description yet. Search engines then choose a part of your text.',
		keywordTitle: 'Focus Keyword',
		keywordHelp: 'What would people type into Google to find this page? For example: chocolate cake recipe.',
		keywordFirst: 'Type it and press Enter',
		keywordNext: 'Add another one',
		keywordMain: 'The checks look for this keyword',
		keywordMakeMain: 'Make this the main keyword',
		pillar: 'This is pillar content',
		pillarHelp: 'A long, complete guide that your shorter posts link to. It should have at least 1,500 words.',
		scoreTip: 'Result of the SEO checks',
		insightsTip: 'How well the text is built, without looking at the keyword',
		scoresTitle: 'What do the two scores mean?',
		scoreHelp: 'SEO is the result of the checks above. Green starts at 81, and you do not need 100. It helps you to check your text, but it is not a ranking in Google: write for your readers first.',
		insightsHelp: 'Insights rates the text without the keyword: its length, subheadings, images and links, and how easy it is to read.',
		linksTitle: 'Links to Your Other Pages',
		linksHelp: 'They lead visitors to more of your pages and help search engines to find them.',
		linksButton: 'Suggest Pages to Link To',
		linksUse: 'Copy an address, select some words in your text and paste it: the words become a link.',
		noLinks: 'There is no other published post or page to link to yet.',
		allLinked: 'Your text already links to the pages that fit.',
		aiTitle: 'Content AI',
		robotsTitle: 'Search Results',
		robotsShow: 'Show this page in search results',
		robotsHidden: 'Search engines are asked to leave this page out. It is not in your sitemap either.',
		robotsMore: 'More rules for search engines',
		canonical: 'Main address of this text (canonical URL)',
		canonicalHelp: 'Only needed if the same text is also published at another address that search engines should show instead. Otherwise leave this empty.',
		breadcrumb: 'Short title for breadcrumbs',
		breadcrumbHelp: 'Shown in a path such as "Home \u203a Recipes \u203a Bread". Leave it empty to use the title.',
		redirect: 'Send visitors to another address',
		redirectHelp: 'Nobody can open this page then: everyone who tries is taken to the new address.',
		redirectTo: 'New address',
		noAdvanced: 'Your user role may not change these settings. An administrator can allow it under VSA Smart SEO > Role Manager.',
		schemaTitle: 'Schema',
		schemaHelp: 'A description of the page for search engines. With it, Google can show extra details, such as a price, a date or a cooking time.',
		schemaEnough: 'That is enough for most pages. Add something only if this page is, for example, a recipe, an event or a product.',
		schemaOff: 'Schema is switched off at the moment. Switch on "Rich Results (Schema)" on the VSA Smart SEO dashboard to use it.',
		schemaAdd: 'Add Schema',
		socialTitle: 'When This Page Is Shared',
		socialHelp: 'See and change the picture, the title and the text that people see when a link to this page is shared on Facebook, WhatsApp, LinkedIn or X.',
		socialButton: 'Edit Social Preview',
		hidden: 'This page is hidden from search engines.',
		redirected: 'Nobody sees this page, because it sends visitors to another address.',
		change: 'Change this'
	};

	// For people who cannot tell the colours of the dots apart.
	const STATUS_NAMES = { pass: 'Good', warn: 'Could be better', fail: 'To do' };

	const CHECK_GROUPS = [
		['basic', 'Basic SEO'],
		['additional', 'Additional SEO'],
		['titleReadability', 'Title'],
		['contentReadability', 'Easy to Read']
	];

	const ROBOTS_RULES = [
		['nofollow', 'Do not follow the links on this page (nofollow)'],
		['noimageindex', 'Keep the images of this page out of image search (noimageindex)'],
		['nosnippet', 'Show no text of this page in the results (nosnippet)'],
		['noarchive', 'Do not offer a saved copy of this page (noarchive, ignored by Google)']
	];

	// Rules with a value. Without "options" the value is a number.
	const ROBOTS_LIMITS = [
		{ key: 'max_snippet', label: 'Longest text in the results, in characters (-1: no limit)' },
		{ key: 'max_video_preview', label: 'Longest video preview, in seconds (-1: no limit)' },
		{ key: 'max_image_preview', label: 'Largest image in the results', options: { large: 'Large', standard: 'Standard', none: 'None' } }
	];

	const REDIRECT_TYPES = {
		301: 'Moved for good (301)',
		302: 'Moved for a while (302)',
		307: 'Moved for a while, keeps the data of forms (307)'
	};

	const AI_TASKS = [
		['titles', 'Titles'],
		['description', 'Descriptions'],
		['faqs', 'Questions & Answers'],
		['outline', 'Outline']
	];

	// Values of the settings that were not changed for a post.
	const DEFAULTS = {
		advancedRobots: {
			max_snippet_enabled: true,
			max_snippet_val: -1,
			max_video_preview_enabled: true,
			max_video_preview_val: -1,
			max_image_preview_enabled: true,
			max_image_preview_val: 'large'
		},
		social: {
			og_title: '',
			og_description: '',
			og_image: '',
			twitter_title: '',
			twitter_description: '',
			twitter_image: '',
			twitter_card_type: '',
			twitter_use_fb: true
		},
		redirect: {
			enabled: false,
			destination_url: '',
			status_code: 301
		}
	};

	/** Completes the settings of a post with the defaults. */
	function fillValues(raw) {
		return {
			title: raw.title || '',
			description: raw.description || '',
			canonical: raw.canonical || '',
			breadcrumb_title: raw.breadcrumb_title || '',
			pillar_content: Boolean(raw.pillar_content),
			focus_keywords: Object.assign({ primary: '', secondary: [] }, raw.focus_keywords),
			robots: Object.assign({}, cfg.defaultRobots, raw.robots),
			advanced_robots: Object.assign({}, DEFAULTS.advancedRobots, raw.advanced_robots),
			social: Object.assign({}, DEFAULTS.social, raw.social),
			redirect: Object.assign({}, DEFAULTS.redirect, raw.redirect),
			schema: Array.isArray(raw.schema) ? raw.schema : []
		};
	}

	/** What the variables in a title or a description stand for. The text of a password-protected post stays out. */
	function getContext(post) {
		return {
			separator: cfg.separator,
			siteName: cfg.siteName,
			siteDesc: cfg.siteDesc,
			variables: cfg.variables,
			postTitle: post.title,
			content: post.isProtected ? '' : post.content,
			excerpt: post.isProtected ? '' : post.excerpt
		};
	}

	/** Checks a post. "post" is what the writer typed, "values" are the settings in the panel. */
	function analyzePost(post, values) {
		return analyze({
			primaryKeyword: values.focus_keywords.primary,
			secondaryKeywords: values.focus_keywords.secondary,
			isPillar: values.pillar_content,
			seoTitle: values.title,
			seoDescription: values.description,
			defaultTitleTemplate: cfg.titleTemplate,
			defaultDescTemplate: cfg.descTemplate,
			slug: post.slug,
			contentHtml: post.content,
			siteUrl: cfg.siteUrl,
			varContext: getContext(post)
		});
	}

	/** Address of the post as people see it. The pattern is, for example, "https://example.com/blog/%slug%/". */
	function pageUrl(slug) {
		return decodeSlug(cfg.urlPattern.replace('%slug%', function () { return slug || '\u2026'; }));
	}

	/** Puts keywords in order without repeating one. The first one is the main keyword. */
	function listKeywords(all) {
		const seen = [];
		const unique = all.map(function (keyword) { return keyword.trim(); }).filter(function (keyword) {
			const isNew = keyword !== '' && seen.indexOf(keyword.toLowerCase()) === -1;
			seen.push(keyword.toLowerCase());
			return isNew;
		});
		return { primary: unique[0] || '', secondary: unique.slice(1) };
	}

	/** Facts about a post that a writer easily overlooks. An entry with "isOwn" can be changed in the Advanced tab. */
	function getNotes(robots, redirect) {
		const notes = cfg.notes.map(function (text) { return { text: text }; });
		if (redirect.enabled && redirect.destination_url) {
			notes.push({ text: TEXT.redirected, isOwn: true });
		}
		if (robots.noindex) {
			notes.push({ text: TEXT.hidden, isOwn: true });
		}
		return notes;
	}

	/** Whether a setting under "More rules for search engines" was changed. */
	function hasSpecialRules(robots, advanced) {
		return ROBOTS_RULES.some(function (rule) { return robots[rule[0]]; }) || Object.keys(DEFAULTS.advancedRobots).some(function (key) {
			return String(advanced[key]) !== String(DEFAULTS.advancedRobots[key]);
		});
	}

	/** The numbers below the keywords. */
	function getFigures(stats) {
		return [
			[String(stats.wordCount), 'Words'],
			[stats.density + '%', 'Share of the keyword'],
			[String(stats.internalLinks), 'Links to this site'],
			[String(stats.externalLinks), 'Links to other sites']
		];
	}

	/** Text of the score on a button or in a title. An empty post has no score yet. */
	function scoreText(analysis, isInsights) {
		const name = isInsights ? 'Insights' : 'SEO';
		return analysis.status === 'none' ? name : name + ' ' + (isInsights ? analysis.insightsScore : analysis.seoScore) + ' / 100';
	}

	/** When "Score Automatically" is on, the score of an unscored post is stored as soon as the post is opened. */
	function storeScore(postId, analysis) {
		if (cfg.autoScore && postId && analysis.seoScore) {
			request(cfg, 'POST', 'audit/score-post', { id: postId, score: analysis.seoScore, insights: analysis.insightsScore }).catch(function () {});
		}
	}

	/** Finds pages to link to that the text does not link to yet. Returns { items, message }. */
	async function findLinks(post, keyword) {
		try {
			const query = new URLSearchParams({ post_id: post.id, title: post.title, keyword: keyword });
			const found = (await request(cfg, 'GET', 'links/suggestions?' + query)).items;
			const items = found.filter(function (item) { return post.content.indexOf('"' + item.url + '"') === -1; });
			return { items: items, message: items.length ? '' : (found.length ? TEXT.allLinked : TEXT.noLinks) };
		} catch (e) {
			return { items: [], message: e.message };
		}
	}

	/** Asks the AI service for a text. Returns { text, message }. */
	async function askAi(task, post, keyword) {
		try {
			const answer = await request(cfg, 'POST', 'ai/suggest', { task: task, title: post.title, keyword: keyword, snippet: stripHtml(post.content).slice(0, 800) });
			return { text: answer.text, message: '' };
		} catch (e) {
			return { text: '', message: e.message };
		}
	}

	function aiHelp() {
		return 'Suggestions by ' + cfg.aiService + '. The title, the focus keyword and the beginning of the text are sent there. Check every suggestion before you use it.';
	}

	/** Name of a schema entry. */
	function schemaName(entry) {
		const kind = entry.type === 'Custom' && entry.customJson && entry.customJson['@type'];
		return kind ? 'Custom (' + kind + ')' : window.VsaSeoSchemaModal.typeLabel(entry.type);
	}

	window.VsaSeoEditor = {
		TEXT: TEXT,
		STATUS_NAMES: STATUS_NAMES,
		CHECK_GROUPS: CHECK_GROUPS,
		ROBOTS_RULES: ROBOTS_RULES,
		ROBOTS_LIMITS: ROBOTS_LIMITS,
		REDIRECT_TYPES: REDIRECT_TYPES,
		AI_TASKS: AI_TASKS,
		fillValues: fillValues,
		getContext: getContext,
		analyzePost: analyzePost,
		pageUrl: pageUrl,
		listKeywords: listKeywords,
		getNotes: getNotes,
		hasSpecialRules: hasSpecialRules,
		getFigures: getFigures,
		scoreText: scoreText,
		storeScore: storeScore,
		findLinks: findLinks,
		askAi: askAi,
		aiHelp: aiHelp,
		schemaName: schemaName
	};
})(window);
