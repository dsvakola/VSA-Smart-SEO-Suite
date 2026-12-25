(function (window) {
	'use strict';

	const { el, field, select, openDialog } = window.VsaSeoCommon;

	// "isShown": Google can show extra details for it, see developers.google.com/search/docs/appearance/structured-data/search-gallery
	const TYPES = {
		Article: { label: 'Article', about: 'A news or blog article. Posts have this already.', isShown: true },
		Event: { label: 'Event', about: 'A concert, a workshop or an online event', isShown: true },
		JobPosting: { label: 'Job', about: 'An open position', isShown: true },
		LocalBusiness: { label: 'Local Business', about: 'A shop, an office or another place for customers', isShown: true },
		Product: { label: 'Product', about: 'Something you sell. WooCommerce products have this already.', isShown: true },
		Recipe: { label: 'Recipe', about: 'Ingredients, steps and times', isShown: true },
		Restaurant: { label: 'Restaurant', about: 'A place to eat', isShown: true },
		SoftwareApplication: { label: 'Software', about: 'A program or an app', isShown: true },
		VideoObject: { label: 'Video', about: 'A page about one video', isShown: true },
		Book: { label: 'Book', about: 'A book with its author' },
		Course: { label: 'Course', about: 'A course or a lesson' },
		Dataset: { label: 'Dataset', about: 'Research data or open data' },
		FactCheck: { label: 'Fact Check', about: 'The check of a claim' },
		FAQPage: { label: 'FAQ', about: 'Questions and answers' },
		HowTo: { label: 'How-To', about: 'Instructions in steps' },
		Movie: { label: 'Movie', about: 'A film with its director' },
		Music: { label: 'Music', about: 'A song or a band' },
		Person: { label: 'Person', about: 'A page about one person' },
		PodcastEpisode: { label: 'Podcast Episode', about: 'One episode of a podcast' },
		Service: { label: 'Service', about: 'Something you do for customers' }
	};

	const NAME = { key: 'name', label: 'Name', hint: 'Leave it empty to use the title of this page.' };
	const DESCRIPTION = { key: 'description', label: 'Description', type: 'textarea', hint: 'Leave it empty to use the beginning of the text.' };
	const CURRENCY = { key: 'currency', label: 'Currency, for example INR or USD', hint: 'Leave it empty for the currency of your shop, or for USD if there is no shop.' };
	const PHONE = { key: 'telephone', label: 'Phone number' };
	const ADDRESS = { key: 'address', label: 'Address', isNeeded: true };
	const PRICE_RANGE = { key: 'priceRange', label: 'Price range, for example $$' };
	const RATING = [
		{ key: 'ratingValue', label: 'Average rating, for example 4.8', hint: 'Enter only real ratings that visitors can also see on this page.' },
		{ key: 'reviewCount', label: 'Number of ratings' }
	];

	const FIELDS = {
		Article: [
			{ key: 'subtype', label: 'Kind of article', options: { Article: 'Article', BlogPosting: 'Blog post', NewsArticle: 'News article' } },
			{ key: 'headline', label: 'Headline', hint: NAME.hint },
			DESCRIPTION
		],
		Book: [NAME, DESCRIPTION, { key: 'author', label: 'Author' }, { key: 'isbn', label: 'ISBN' }, { key: 'edition', label: 'Edition' }],
		Course: [NAME, DESCRIPTION, { key: 'provider', label: 'Who offers the course', hint: 'Leave it empty for the name of this site.' }, { key: 'courseMode', label: 'How it takes place', options: { online: 'Online', onsite: 'On site', blended: 'Both' } }],
		Dataset: [NAME, DESCRIPTION, { key: 'license', label: 'Web address of the license', type: 'url' }],
		Event: [
			NAME,
			DESCRIPTION,
			{ key: 'startDate', label: 'Start', type: 'datetime-local', isNeeded: true },
			{ key: 'endDate', label: 'End', type: 'datetime-local' },
			{ key: 'location', label: 'Place and address, or the web address of an online event', hint: 'Leave it empty if the event takes place on this page.' },
			{ key: 'price', label: 'Price of a ticket' },
			CURRENCY
		],
		FactCheck: [
			{ key: 'claimReviewed', label: 'The claim', isNeeded: true },
			{ key: 'alternateName', label: 'Your result in a few words, for example Mostly true', isNeeded: true },
			{ key: 'ratingValue', label: 'Your result as a number, from 1 (false) to 5 (true)' }
		],
		JobPosting: [
			{ key: 'name', label: 'Job title', hint: NAME.hint },
			DESCRIPTION,
			{ key: 'organization', label: 'Employer', hint: 'Leave it empty for the name of this site.' },
			{ key: 'employmentType', label: 'Kind of job', options: { FULL_TIME: 'Full time', PART_TIME: 'Part time', CONTRACTOR: 'Contractor', TEMPORARY: 'Temporary', INTERN: 'Internship' } },
			{ key: 'location', label: 'Place of work', isNeeded: true },
			{ key: 'validThrough', label: 'Last day to apply', type: 'date' }
		],
		LocalBusiness: [NAME, DESCRIPTION, ADDRESS, PHONE, { key: 'openingHours', label: 'Opening hours, for example Mo-Sa 09:00-18:00' }, PRICE_RANGE],
		Movie: [NAME, DESCRIPTION, { key: 'director', label: 'Director' }, { key: 'dateCreated', label: 'Release date', type: 'date' }],
		Music: [NAME, DESCRIPTION, { key: 'subtype', label: 'This page is about', options: { MusicRecording: 'A song', MusicGroup: 'A band or a singer' } }, { key: 'artist', label: 'Band or singer of the song' }],
		Person: [NAME, DESCRIPTION, { key: 'jobTitle', label: 'Job title' }, { key: 'url', label: 'Web address of the profile', type: 'url', hint: 'Leave it empty for the address of this page.' }],
		PodcastEpisode: [NAME, DESCRIPTION, { key: 'seriesName', label: 'Name of the podcast' }, { key: 'episodeNumber', label: 'Number of the episode' }, { key: 'audioUrl', label: 'Web address of the audio file', type: 'url' }],
		Product: [
			NAME,
			DESCRIPTION,
			{ key: 'price', label: 'Price', hint: 'For a WooCommerce product, leave the price, the SKU and the ratings empty: they are filled in for you.' },
			CURRENCY,
			{ key: 'availability', label: 'Availability', options: { 'https://schema.org/InStock': 'In stock', 'https://schema.org/OutOfStock': 'Out of stock', 'https://schema.org/PreOrder': 'Can be pre-ordered' } },
			{ key: 'brand', label: 'Brand' },
			{ key: 'sku', label: 'SKU (article number)' }
		].concat(RATING),
		Recipe: [
			NAME,
			DESCRIPTION,
			{ key: 'prepTime', label: 'Preparation time, for example 15 minutes' },
			{ key: 'cookTime', label: 'Cooking time, for example 1 hour 30 minutes' },
			{ key: 'yield', label: 'Amount, for example 4 servings' },
			{ key: 'ingredients', label: 'Ingredients, one per line', type: 'textarea' },
			{ key: 'instructions', label: 'Steps, one per line', type: 'textarea' }
		],
		Restaurant: [NAME, DESCRIPTION, { key: 'cuisine', label: 'Cuisine, for example Indian' }, ADDRESS, PHONE, PRICE_RANGE],
		Service: [NAME, DESCRIPTION, { key: 'serviceType', label: 'Kind of service, for example Plumbing' }, { key: 'areaServed', label: 'Area, for example Pune' }],
		SoftwareApplication: [
			NAME,
			DESCRIPTION,
			{ key: 'os', label: 'Operating system, for example Windows 11' },
			{ key: 'category', label: 'Category, for example EducationalApplication or BusinessApplication' },
			{ key: 'price', label: 'Price (0 if it is free)' },
			CURRENCY
		].concat(RATING),
		VideoObject: [
			NAME,
			DESCRIPTION,
			{ key: 'embedUrl', label: 'Web address of the video player, for example https://www.youtube.com/embed/...', type: 'url' },
			{ key: 'contentUrl', label: 'Web address of the video file, if there is one', type: 'url' },
			{ key: 'thumbnailUrl', label: 'Web address of a preview image', type: 'url', hint: 'Leave it empty for the image of this page.' },
			{ key: 'duration', label: 'Length, for example 5:30' }
		]
	};

	// Lists of questions or steps: names of the two fields and what they are called.
	const LISTS = {
		FAQPage: { key: 'items', title: 'question', text: 'answer', titleLabel: 'Question', textLabel: 'Answer', add: 'Add a Question', isComplete: function (item) { return item.question && item.answer; }, missing: 'Write at least one question with its answer.' },
		HowTo: { key: 'steps', title: 'name', text: 'text', titleLabel: 'Step', textLabel: 'What to do', add: 'Add a Step', isComplete: function (item) { return item.name || item.text; }, missing: 'Write at least one step.' }
	};
	const HOWTO_FIELDS = [NAME, { key: 'totalTime', label: 'Time needed for everything, for example 20 minutes' }];

	function hasOffer(fields) {
		return Boolean(fields.price || (fields.ratingValue && fields.reviewCount));
	}

	function typeLabel(type) {
		return TYPES[type] ? TYPES[type].label : type;
	}

	/** Reads schema that was pasted, with or without the <script> tag around it. Throws an error with a message. */
	function readCustom(text) {
		const json = String(text).replace(/^[\s\S]*?<script[^>]*>/i, '').replace(/<\/script>[\s\S]*$/i, '').trim();
		let data;
		try {
			data = JSON.parse(json);
		} catch (e) {
			throw new Error('This is not valid JSON: ' + e.message);
		}
		if (Array.isArray(data) && data.length === 1) {
			data = data[0];
		}
		if (data && Array.isArray(data['@graph']) && data['@graph'].length === 1) {
			data = data['@graph'][0];
		}
		if (Array.isArray(data) || (data && data['@graph'])) {
			throw new Error('This text describes several things. Add them one by one: each starts with { and contains its own "@type".');
		}
		if (!data || typeof data !== 'object' || !data['@type']) {
			throw new Error('The text must contain "@type", for example "@type": "Hotel".');
		}
		return data;
	}

	/**
	 * Opens the dialog. opts: entry (to change one), postType and onSave(entry).
	 */
	function open(opts) {
		const isEditing = Boolean(opts.entry);
		const state = {
			view: isEditing ? (opts.entry.type === 'Custom' ? 'custom' : 'form') : 'types',
			entry: isEditing ? JSON.parse(JSON.stringify(opts.entry)) : null,
			customText: '',
			error: ''
		};
		if (state.view === 'custom') {
			const custom = state.entry.customJson;
			state.customText = typeof custom === 'string' ? custom : JSON.stringify(custom, null, 2);
		}
		const { box, show: fill, close } = openDialog('vsa-seo-schema-modal', 'vsa-seo-schema-modal', isEditing ? 'Edit Schema' : 'Add Schema');

		function show(view) {
			state.view = view;
			state.error = '';
			draw();
		}

		function save() {
			const wrong = Array.from(box.querySelectorAll('input, textarea')).find(function (input) { return !input.checkValidity(); });
			if (wrong) {
				wrong.reportValidity(); // The browser says what is missing.
				return;
			}
			const list = LISTS[state.entry && state.entry.type];
			try {
				if (state.view === 'custom') {
					state.entry = { type: 'Custom', fields: {}, customJson: readCustom(state.customText) };
				} else if (list && !state.entry.fields[list.key].some(list.isComplete)) {
					throw new Error(list.missing);
				} else if (state.entry.type === 'Product' && opts.postType !== 'product' && !hasOffer(state.entry.fields)) {
					throw new Error('Enter a price, or the average rating and the number of ratings. Without them, search engines report an error for a product.');
				}
			} catch (e) {
				state.error = e.message;
				draw();
				return;
			}
			opts.onSave(state.entry);
			close();
		}

		function choose(type) {
			state.entry = { type: type, fields: {} };
			show('form');
			const first = box.querySelector('.vsa-seo-modal-body input, .vsa-seo-modal-body select');
			first.focus();
		}

		function drawTiles(isShown) {
			return el('div', { className: 'vsa-seo-schema-grid' }, Object.keys(TYPES).filter(function (type) {
				return Boolean(TYPES[type].isShown) === isShown;
			}).map(function (type) {
				return el('button', { type: 'button', className: 'vsa-seo-schema-tile', onClick: function () { choose(type); } }, [
					el('strong', null, TYPES[type].label),
					el('span', { className: 'vsa-seo-help' }, TYPES[type].about)
				]);
			}));
		}

		function drawTypes() {
			return [
				el('p', { className: 'vsa-seo-help' }, 'What is this page about? You can add more than one.'),
				el('h3', { className: 'vsa-seo-section-title' }, 'Google can show extra details for these'),
				drawTiles(true),
				el('h3', { className: 'vsa-seo-section-title' }, 'These describe a page better, but Google shows nothing extra for them'),
				drawTiles(false)
			];
		}

		function drawField(config) {
			const fields = state.entry.fields;
			const value = fields[config.key] || '';
			const store = function (e) { fields[config.key] = e.target.value; };
			let control;
			if (config.options) {
				control = select(config.options, value || Object.keys(config.options)[0], function (chosen) { fields[config.key] = chosen; });
			} else if (config.type === 'textarea') {
				control = el('textarea', { rows: 3, onInput: store }, value);
			} else {
				// A date that was typed in another form can only be shown as text.
				const isPicked = !value || /^\d{4}-\d\d-\d\d(T\d\d:\d\d)?$/.test(value);
				const type = /^date/.test(config.type) && !isPicked ? 'text' : (config.type || 'text');
				control = el('input', { type: type, value: value, onInput: store });
			}
			control.required = Boolean(config.isNeeded);
			return field(config.label + (config.isNeeded ? ' (needed)' : ''), control, config.hint);
		}

		function drawList(list) {
			const items = state.entry.fields[list.key];
			return [
				items.map(function (item, index) {
					const name = list.titleLabel + ' ' + (index + 1);
					return el('div', { className: 'vsa-seo-repeater-card' }, [
						field(name, el('input', { type: 'text', value: item[list.title] || '', onInput: function (e) { item[list.title] = e.target.value; } })),
						field(list.textLabel, el('textarea', { rows: 2, onInput: function (e) { item[list.text] = e.target.value; } }, item[list.text] || '')),
						items.length > 1 ? el('button', {
							type: 'button',
							className: 'button-link button-link-delete',
							'aria-label': 'Remove ' + name,
							onClick: function () {
								items.splice(index, 1);
								draw();
							}
						}, 'Remove') : null
					]);
				}),
				el('button', {
					type: 'button',
					className: 'button',
					onClick: function () {
						items.push({});
						draw();
						const cards = box.querySelectorAll('.vsa-seo-repeater-card');
						cards[cards.length - 1].querySelector('input').focus();
					}
				}, list.add)
			];
		}

		function drawForm() {
			const list = LISTS[state.entry.type];
			state.entry.fields = Object.assign({}, state.entry.fields);
			if (list && !Array.isArray(state.entry.fields[list.key])) {
				state.entry.fields[list.key] = [{}];
			}
			const configs = list ? (state.entry.type === 'HowTo' ? HOWTO_FIELDS : []) : (FIELDS[state.entry.type] || [NAME, DESCRIPTION]);
			return [
				el('h3', { className: 'vsa-seo-section-title' }, typeLabel(state.entry.type)),
				configs.map(drawField),
				list ? drawList(list) : null
			];
		}

		function drawCustom() {
			return [
				field('JSON-LD', el('textarea', {
					rows: 12,
					className: 'vsa-seo-code',
					spellcheck: 'false',
					onInput: function (e) { state.customText = e.target.value; }
				}, state.customText), 'Paste schema that you got from somebody else or from a tool. It must contain "@type".')
			];
		}

		function draw() {
			const views = { types: drawTypes, form: drawForm, custom: drawCustom };
			fill([
				state.error ? el('p', { className: 'vsa-seo-modal-error', role: 'alert' }, state.error) : null,
				views[state.view]()
			], [
				state.view === 'types' ? el('button', { type: 'button', className: 'button-link', onClick: function () { show('custom'); } }, 'For experts: paste your own schema') : null,
				state.view !== 'types' && !isEditing ? el('button', { type: 'button', className: 'button-link', onClick: function () { show('types'); } }, 'Back') : null,
				el('span', { className: 'vsa-seo-modal-space' }),
				el('button', { type: 'button', className: 'button', onClick: close }, 'Cancel'),
				state.view !== 'types' ? el('button', { type: 'button', className: 'button button-primary', onClick: save }, isEditing ? 'Apply' : 'Add to This Page') : null
			]);
		}

		draw();
	}

	/**
	 * Name of the schema that every post of this type gets by itself, or '' when the post has one of that kind.
	 */
	function defaultLabel(postType, entries) {
		const kinds = [];
		entries.forEach(function (entry) {
			let custom = entry.customJson;
			if (typeof custom === 'string') {
				try { custom = JSON.parse(custom); } catch (e) { custom = null; }
			}
			kinds.push(entry.type);
			if (entry.type === 'Custom' && custom) {
				[].concat(custom['@type'] || []).forEach(function (kind) { kinds.push(kind); });
			}
		});
		const defaults = {
			post: { label: 'Article', kinds: ['Article', 'BlogPosting', 'NewsArticle'] },
			product: { label: 'Product, with its data from WooCommerce', kinds: ['Product', 'ProductGroup'] }
		};
		const own = defaults[postType] || { label: 'Web page', kinds: [] };
		return own.kinds.some(function (kind) { return kinds.indexOf(kind) !== -1; }) ? '' : own.label;
	}

	window.VsaSeoSchemaModal = {
		open: open,
		defaultLabel: defaultLabel,
		typeLabel: typeLabel
	};
})(window);
