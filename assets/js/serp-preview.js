/**
 * Dialog with a preview of the page in Google, on Facebook and on X, and the fields to change it.
 */
(function (window) {
	'use strict';

	const { el, field, select, openDialog } = window.VsaSeoCommon;
	const { resolveVariables, textLength } = window.VsaSeoAnalyzer;
	const { TEXT, getContext, pageUrl } = window.VsaSeoEditor;
	const cfg = window.vsaSeoEditorData;

	const VARIABLES = [
		['%title%', 'Title', 'The title of this page'],
		['%sep%', 'Separator', 'The sign between two parts, for example a dash'],
		['%sitename%', 'Site name', 'The name of your website'],
		['%category%', 'Category', 'The first category of this post'],
		['%currentyear%', 'Year', 'The current year']
	];

	function cut(text, limit) {
		return textLength(text) > limit ? Array.from(text).slice(0, limit - 3).join('') + '...' : text;
	}

	/** A bar that shows whether a text has a good length. */
	function lengthMeter(min, max) {
		const fill = el('div');
		const count = el('p', { className: 'vsa-seo-help' });
		return {
			node: el('div', null, [el('div', { className: 'vsa-seo-meter' }, fill), count]),
			update: function (text) {
				const length = textLength(text);
				fill.className = 'vsa-seo-meter-fill ' + (length >= min && length <= max ? 'is-good' : 'is-ok');
				fill.style.width = Math.min(100, Math.round((length / max) * 100)) + '%';
				count.textContent = length + ' characters (good: ' + min + ' to ' + max + ')';
			}
		};
	}

	/**
	 * Pictures that can stand for the page, in the order in which the site chooses one: the featured image, the
	 * images in the text, the picture in the settings.
	 */
	function listPictures(post) {
		const pictures = [{ url: post.featuredImage }];
		if (!post.isProtected) {
			new DOMParser().parseFromString(post.content, 'text/html').querySelectorAll('img[src]').forEach(function (img) {
				let url;
				try {
					url = new URL(img.getAttribute('src'), cfg.siteUrl).href;
				} catch (e) {
					return;
				}
				if (/^https?:/.test(url) && !/\.svgz?([?#]|$)/i.test(url)) {
					// "cake-150x150.jpg" is a small copy of "cake.jpg".
					pictures.push({ url: url.replace(/-\d+x\d+(?=\.\w+$)/, ''), isFromText: true }, { url: url, isFromText: true });
				}
			});
		}
		return pictures.concat({ url: cfg.defaultSocialImage }).filter(function (picture) { return picture.url; });
	}

	/** Shows the first picture that can be loaded. Icons in the text do not count. */
	function showPicture(box, pictures) {
		if (!pictures.length) {
			box.replaceChildren(el('p', { className: 'vsa-seo-social-empty' }, 'No picture yet. Choose one below or set a featured image.'));
			return;
		}
		const next = function () { showPicture(box, pictures.slice(1)); };
		const image = el('img', {
			alt: '',
			onError: next,
			onLoad: function () {
				if (pictures[0].isFromText && Math.min(image.naturalWidth, image.naturalHeight) < 200) {
					next();
				}
			}
		});
		image.src = pictures[0].url;
		box.replaceChildren(image);
	}

	/**
	 * Opens the dialog.
	 *
	 * opts: tab ("search" or "social"), post, values (settings of the post) and onChange(patch), which receives every
	 * change as { title }, { description }, { social } or { slug }.
	 */
	function open(opts) {
		const { post } = opts;
		const context = getContext(post);
		const state = {
			tab: opts.tab,
			device: 'desktop',
			network: 'og',
			title: opts.values.title,
			description: opts.values.description,
			social: opts.values.social,
			slug: post.slug
		};
		const { box, show, close } = openDialog('vsa-seo-snippet-modal', '', 'Search and Social Preview');
		let refresh = null;

		function change(patch) {
			Object.assign(state, patch);
			opts.onChange(patch);
			refresh();
		}

		function changeSocial(key, value) {
			const patch = {};
			patch[key] = value;
			change({ social: Object.assign({}, state.social, patch) });
		}

		function resolve(own, template) {
			return resolveVariables(own || template, context);
		}

		/** Buttons of which one is pressed. "key" is the part of the state that they change. */
		function switcher(className, key, options) {
			return el('div', { className: className, 'data-switch': key }, options.map(function (option) {
				const isActive = state[key] === option[0];
				return el('button', {
					type: 'button',
					className: isActive ? 'is-active' : '',
					'aria-pressed': isActive,
					onClick: function () {
						state[key] = option[0];
						draw();
						box.querySelector('[data-switch="' + key + '"] .is-active').focus();
					}
				}, option[1]);
			}));
		}

		function drawSearch() {
			const card = { url: el('div', { className: 'vsa-seo-serp-url' }), title: el('div', { className: 'vsa-seo-serp-title' }), text: el('div', { className: 'vsa-seo-serp-desc' }) };
			const titleMeter = lengthMeter(30, 60);
			const textMeter = lengthMeter(70, 160);
			const title = el('input', {
				type: 'text',
				value: state.title,
				placeholder: resolve('', cfg.titleTemplate),
				onInput: function () { change({ title: title.value }); }
			});
			title.setSelectionRange(state.title.length, state.title.length);

			refresh = function () {
				const texts = [resolve(state.title, cfg.titleTemplate), resolve(state.description, cfg.descTemplate)];
				card.url.textContent = pageUrl(state.slug);
				card.title.textContent = cut(texts[0], 65);
				card.text.textContent = cut(texts[1], 160) || TEXT.noDescription;
				titleMeter.update(texts[0]);
				textMeter.update(texts[1]);
			};

			return [
				switcher('vsa-seo-social-switch', 'device', [['desktop', 'Computer'], ['mobile', 'Phone']]),
				el('div', { className: 'vsa-seo-serp-card' + (state.device === 'mobile' ? ' is-mobile' : '') }, [card.url, card.title, card.text]),
				el('p', { className: 'vsa-seo-help' }, 'This is how the page can look in Google. Sometimes Google chooses another title or text.'),
				field('SEO title', title, 'Leave it empty to use the title shown in grey.'),
				titleMeter.node,
				el('div', { className: 'vsa-seo-var-bar' }, [
					el('span', { className: 'vsa-seo-help' }, 'Insert:'),
					VARIABLES.map(function (variable) {
						return el('button', {
							type: 'button',
							className: 'vsa-seo-var-btn',
							title: variable[2],
							onClick: function () {
								const before = title.value.slice(0, title.selectionStart);
								title.setRangeText((/\S$/.test(before) ? ' ' : '') + variable[0], title.selectionStart, title.selectionEnd, 'end');
								title.focus();
								change({ title: title.value });
							}
						}, variable[1]);
					})
				]),
				field('Description', el('textarea', {
					rows: 3,
					placeholder: resolve('', cfg.descTemplate),
					onInput: function (e) { change({ description: e.target.value }); }
				}, state.description), 'One or two sentences that make people want to open the page.'),
				textMeter.node,
				post.canEditSlug && cfg.urlPattern.indexOf('%slug%') !== -1 ? field('Address of this page (slug)', el('input', {
					type: 'text',
					value: state.slug,
					onInput: function (e) { change({ slug: e.target.value.toLowerCase().replace(/\s+/g, '-') }); },
					onChange: function (e) { e.target.value = state.slug; }
				}), 'A few words with hyphens between them. It is best to choose them before you publish the page.') : null
			];
		}

		function drawSocial() {
			const isX = state.network === 'twitter';
			const isShared = isX && state.social.twitter_use_fb;
			const card = { picture: el('div', { className: 'vsa-seo-social-picture' }), title: el('div', { className: 'vsa-seo-social-title' }), text: el('div', { className: 'vsa-seo-social-desc' }) };
			const cardNode = el('div', { className: 'vsa-seo-social-card' }, [
				card.picture,
				el('div', { className: 'vsa-seo-social-meta' }, [el('div', { className: 'vsa-seo-social-domain' }, new URL(cfg.siteUrl).hostname), card.title, card.text])
			]);
			const automatic = [resolve(state.title, cfg.titleTemplate), resolve(state.description, cfg.descTemplate)];
			// X uses each text of the Facebook tab that it has none of its own for, just as on the site.
			const read = function (key) { return (isX && !isShared && state.social['twitter_' + key]) || state.social['og_' + key]; };
			let shown = null;

			refresh = function () {
				const size = state.social.twitter_card_type || cfg.cardType;
				cardNode.className = 'vsa-seo-social-card' + (isX && size === 'summary' ? ' is-small' : '');
				card.title.textContent = resolve(read('title'), '') || automatic[0];
				card.text.textContent = cut(resolve(read('description'), '') || automatic[1], 140);
				if (shown !== read('image')) {
					shown = read('image');
					showPicture(card.picture, shown ? [{ url: shown }] : listPictures(post));
				}
			};

			const names = ['image', 'title', 'description'].map(function (key) { return state.network + '_' + key; });
			const picture = el('input', { type: 'url', value: state.social[names[0]], onChange: function () { changeSocial(names[0], picture.value.trim()); } });
			const chooser = el('button', {
				type: 'button',
				className: 'button',
				onClick: function () {
					const frame = window.wp.media({ title: 'Choose an Image', library: { type: 'image' }, button: { text: 'Use This Image' }, multiple: false });
					frame.on('select', function () {
						picture.value = frame.state().get('selection').first().toJSON().url;
						changeSocial(names[0], picture.value);
					});
					frame.open();
				}
			}, 'Choose Image');

			return [
				switcher('vsa-seo-social-switch', 'network', [['og', 'Facebook, WhatsApp, LinkedIn'], ['twitter', 'X (Twitter)']]),
				cardNode,
				isX ? field('Size of the picture on X', select({ '': 'As in the settings', summary_large_image: 'Large', summary: 'Small' }, state.social.twitter_card_type, function (value) { changeSocial('twitter_card_type', value); })) : null,
				isX ? el('label', { className: 'vsa-seo-checkbox-label' }, [
					el('input', {
						type: 'checkbox',
						checked: isShared,
						onChange: function (e) {
							changeSocial('twitter_use_fb', e.target.checked);
							draw();
						}
					}),
					'Use the same picture and texts as on Facebook'
				]) : null,
				isShared ? null : [
					field('Picture', picture, isX ? 'Leave it empty to use the picture for Facebook.' : 'Leave it empty to use the featured image or the first image in the text. A good size is 1200 x 630 pixels.'),
					el('p', null, chooser),
					field('Title', el('input', { type: 'text', value: state.social[names[1]], placeholder: automatic[0], onInput: function (e) { changeSocial(names[1], e.target.value); } })),
					field('Text', el('textarea', { rows: 2, placeholder: automatic[1], onInput: function (e) { changeSocial(names[2], e.target.value); } }, state.social[names[2]]))
				]
			];
		}

		function draw() {
			const isSearch = state.tab === 'search';
			show([
				switcher('vsa-seo-modal-tabs', 'tab', [['search', 'Google'], ['social', 'Social Media']]),
				isSearch ? drawSearch() : drawSocial()
			], [
				el('span', { className: 'vsa-seo-help' }, 'Save or update the page to keep your changes.'),
				el('span', { className: 'vsa-seo-modal-space' }),
				el('button', { type: 'button', className: 'button button-primary', onClick: close }, 'Done')
			]);
			refresh();
		}

		draw();
		box.querySelector('input').focus();
	}

	window.VsaSeoPreview = { open: open };
})(window);
