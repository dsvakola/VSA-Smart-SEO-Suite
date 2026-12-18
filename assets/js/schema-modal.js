(function (window) {
	'use strict';

	const SCHEMA_TYPES = [
		{ type: 'Article', label: 'Article', desc: 'Article, BlogPosting, or NewsArticle' },
		{ type: 'Book', label: 'Book', desc: 'Book title, author, ISBN, edition' },
		{ type: 'Course', label: 'Course', desc: 'Educational courses and lessons' },
		{ type: 'Dataset', label: 'Dataset', desc: 'Structured research or open dataset' },
		{ type: 'Event', label: 'Event', desc: 'Workshops, webinars, or live events' },
		{ type: 'FAQPage', label: 'FAQ', desc: 'Multiple Question & Answer pairs' },
		{ type: 'FactCheck', label: 'Fact Check', desc: 'ClaimReview verification & rating' },
		{ type: 'HowTo', label: 'HowTo', desc: 'Step-by-step instructional guide' },
		{ type: 'JobPosting', label: 'Job Posting', desc: 'Careers, employment type, location' },
		{ type: 'LocalBusiness', label: 'Local Business', desc: 'Address, phone, hours, price range' },
		{ type: 'Movie', label: 'Movie', desc: 'Film title, director, release date' },
		{ type: 'Music', label: 'Music', desc: 'MusicGroup or MusicRecording' },
		{ type: 'Person', label: 'Person', desc: 'Author, educator, or profile page' },
		{ type: 'PodcastEpisode', label: 'Podcast Episode', desc: 'Episode number, audio URL, series' },
		{ type: 'Product', label: 'Product', desc: 'Auto-syncs WooCommerce or manual offer' },
		{ type: 'Recipe', label: 'Recipe', desc: 'Prep/cook times, ingredients, steps' },
		{ type: 'Restaurant', label: 'Restaurant', desc: 'Cuisine, phone, address, price range' },
		{ type: 'Service', label: 'Service', desc: 'Service type and area served' },
		{ type: 'SoftwareApplication', label: 'Software', desc: 'OS, category, offer price' },
		{ type: 'VideoObject', label: 'Video', desc: 'Thumbnail, upload date, duration, URL' }
	];

	function el(tag, attrs, children) {
		const node = document.createElement(tag);
		if (attrs) {
			Object.keys(attrs).forEach(function (k) {
				const v = attrs[k];
				if (k === 'className') {
					node.className = v;
				} else if (k === 'checked' || k === 'disabled' || k === 'selected') {
					node[k] = Boolean(v);
				} else if (k.indexOf('on') === 0 && typeof v === 'function') {
					node.addEventListener(k.slice(2).toLowerCase(), v);
				} else if (v !== null && v !== undefined) {
					node.setAttribute(k, String(v));
				}
			});
		}
		if (Array.isArray(children)) {
			children.forEach(function (c) {
				if (c === null || c === undefined || c === false) return;
				if (typeof c === 'string' || typeof c === 'number') {
					node.appendChild(document.createTextNode(String(c)));
				} else {
					node.appendChild(c);
				}
			});
		} else if (typeof children === 'string' || typeof children === 'number') {
			node.appendChild(document.createTextNode(String(children)));
		} else if (children instanceof Node) {
			node.appendChild(children);
		}
		return node;
	}

	function getFieldConfigs(type) {
		const common = [
			{ key: 'name', label: 'Name / Title (leave blank to use %title%)', type: 'text' },
			{ key: 'description', label: 'Description (leave blank to use %excerpt%)', type: 'textarea' }
		];

		switch (type) {
			case 'Article':
				return [
					{ key: 'subtype', label: 'Article Type', type: 'select', options: ['Article', 'BlogPosting', 'NewsArticle'] },
					{ key: 'headline', label: 'Headline (optional override)', type: 'text' },
					{ key: 'description', label: 'Description', type: 'textarea' }
				];
			case 'Book':
				return common.concat([
					{ key: 'author', label: 'Author Name', type: 'text' },
					{ key: 'isbn', label: 'ISBN', type: 'text' },
					{ key: 'edition', label: 'Book Edition', type: 'text' }
				]);
			case 'Course':
				return common.concat([
					{ key: 'provider', label: 'Course Provider / Academy', type: 'text' },
					{ key: 'courseMode', label: 'Course Mode', type: 'select', options: ['online', 'onsite', 'blended'] }
				]);
			case 'Dataset':
				return common.concat([
					{ key: 'license', label: 'License URL (e.g. https://creativecommons.org/licenses/by/4.0/)', type: 'url' }
				]);
			case 'Event':
				return common.concat([
					{ key: 'startDate', label: 'Start Date/Time (ISO 8601, e.g. 2026-12-25T10:00)', type: 'text' },
					{ key: 'endDate', label: 'End Date/Time', type: 'text' },
					{ key: 'location', label: 'Venue / Online Platform', type: 'text' },
					{ key: 'price', label: 'Ticket Price (optional)', type: 'text' },
					{ key: 'currency', label: 'Currency (e.g. INR, USD)', type: 'text' }
				]);
			case 'FactCheck':
				return [
					{ key: 'claimReviewed', label: 'Claim Reviewed', type: 'text' },
					{ key: 'ratingValue', label: 'Rating (1 to 5)', type: 'text' },
					{ key: 'alternateName', label: 'Verdict Label (e.g. True, False, Mostly True)', type: 'text' }
				];
			case 'JobPosting':
				return common.concat([
					{ key: 'organization', label: 'Hiring Organization', type: 'text' },
					{ key: 'employmentType', label: 'Employment Type', type: 'select', options: ['FULL_TIME', 'PART_TIME', 'CONTRACTOR', 'INTERN'] },
					{ key: 'location', label: 'Job Location', type: 'text' },
					{ key: 'validThrough', label: 'Valid Through (YYYY-MM-DD)', type: 'text' }
				]);
			case 'LocalBusiness':
				return common.concat([
					{ key: 'address', label: 'Street Address', type: 'text' },
					{ key: 'telephone', label: 'Telephone', type: 'text' },
					{ key: 'openingHours', label: 'Opening Hours (e.g. Mo-Sa 09:00-18:00)', type: 'text' },
					{ key: 'priceRange', label: 'Price Range (e.g. $$)', type: 'text' }
				]);
			case 'Movie':
				return common.concat([
					{ key: 'director', label: 'Director', type: 'text' },
					{ key: 'dateCreated', label: 'Release Date (YYYY-MM-DD)', type: 'text' }
				]);
			case 'Music':
				return common.concat([
					{ key: 'subtype', label: 'Music Type', type: 'select', options: ['MusicRecording', 'MusicGroup'] },
					{ key: 'artist', label: 'Artist / Group Name', type: 'text' }
				]);
			case 'Person':
				return common.concat([
					{ key: 'jobTitle', label: 'Job Title / Designation', type: 'text' },
					{ key: 'url', label: 'Profile URL', type: 'url' }
				]);
			case 'PodcastEpisode':
				return common.concat([
					{ key: 'seriesName', label: 'Podcast Series Name', type: 'text' },
					{ key: 'episodeNumber', label: 'Episode Number', type: 'text' },
					{ key: 'audioUrl', label: 'Audio File URL (MP3/M4A)', type: 'url' }
				]);
			case 'Product':
				return common.concat([
					{ key: 'brand', label: 'Brand Name', type: 'text' },
					{ key: 'sku', label: 'SKU (auto-filled for WooCommerce)', type: 'text' },
					{ key: 'price', label: 'Price (auto-filled for WooCommerce)', type: 'text' },
					{ key: 'currency', label: 'Currency (e.g. INR, USD)', type: 'text' },
					{ key: 'availability', label: 'Availability', type: 'select', options: ['https://schema.org/InStock', 'https://schema.org/OutOfStock', 'https://schema.org/PreOrder'] },
					{ key: 'ratingValue', label: 'Rating Value (e.g. 4.8)', type: 'text' },
					{ key: 'reviewCount', label: 'Review Count', type: 'text' }
				]);
			case 'Recipe':
				return common.concat([
					{ key: 'prepTime', label: 'Prep Time (ISO, e.g. PT15M)', type: 'text' },
					{ key: 'cookTime', label: 'Cook Time (ISO, e.g. PT30M)', type: 'text' },
					{ key: 'yield', label: 'Servings / Yield', type: 'text' },
					{ key: 'ingredients', label: 'Ingredients (one per line)', type: 'textarea' },
					{ key: 'instructions', label: 'Instructions Summary', type: 'textarea' }
				]);
			case 'Restaurant':
				return common.concat([
					{ key: 'cuisine', label: 'Serves Cuisine', type: 'text' },
					{ key: 'telephone', label: 'Telephone', type: 'text' },
					{ key: 'address', label: 'Address', type: 'text' },
					{ key: 'priceRange', label: 'Price Range (e.g. $$)', type: 'text' }
				]);
			case 'Service':
				return common.concat([
					{ key: 'serviceType', label: 'Service Type', type: 'text' },
					{ key: 'areaServed', label: 'Area Served', type: 'text' }
				]);
			case 'SoftwareApplication':
				return common.concat([
					{ key: 'os', label: 'Operating System (e.g. Windows, Web)', type: 'text' },
					{ key: 'category', label: 'Application Category (e.g. EducationalApplication)', type: 'text' },
					{ key: 'price', label: 'Price (0 for free)', type: 'text' },
					{ key: 'currency', label: 'Currency (e.g. USD)', type: 'text' }
				]);
			case 'VideoObject':
				return common.concat([
					{ key: 'thumbnailUrl', label: 'Thumbnail URL', type: 'url' },
					{ key: 'duration', label: 'Duration (ISO, e.g. PT5M30S)', type: 'text' },
					{ key: 'embedUrl', label: 'Embed URL (YouTube/Vimeo)', type: 'url' },
					{ key: 'contentUrl', label: 'Direct Video File URL', type: 'url' }
				]);
			default:
				return common;
		}
	}

	function open(opts) {
		const existing = document.getElementById('vsa-seo-schema-modal');
		if (existing) {
			existing.remove();
		}

		const editingEntry = opts.entry ? JSON.parse(JSON.stringify(opts.entry)) : null;
		const state = {
			mode: editingEntry ? (editingEntry.type === 'Custom' ? 'custom' : 'configure') : 'templates',
			modalTab: editingEntry && editingEntry.type === 'Custom' ? 'custom' : 'templates',
			entry: editingEntry || { type: 'Article', fields: {}, customJson: '' },
			errorMsg: ''
		};

		if (state.entry.type === 'FAQPage' && (!state.entry.fields || !Array.isArray(state.entry.fields.items))) {
			state.entry.fields = Object.assign({}, state.entry.fields, { items: [{ question: '', answer: '' }] });
		}
		if (state.entry.type === 'HowTo' && (!state.entry.fields || !Array.isArray(state.entry.fields.steps))) {
			state.entry.fields = Object.assign({}, state.entry.fields, { steps: [{ name: '', text: '' }] });
		}

		const backdrop = el('div', { id: 'vsa-seo-schema-modal', className: 'vsa-seo-modal-backdrop' });
		const modal = el('div', { className: 'vsa-seo-modal vsa-seo-schema-modal', role: 'dialog', 'aria-modal': 'true' });
		backdrop.appendChild(modal);

		function closeModal() {
			backdrop.remove();
			document.removeEventListener('keydown', onEsc);
		}

		function onEsc(e) {
			if (e.key === 'Escape') {
				closeModal();
			}
		}

		document.addEventListener('keydown', onEsc);
		backdrop.addEventListener('click', function (e) {
			if (e.target === backdrop) {
				closeModal();
			}
		});

		function saveEntry() {
			if (state.mode === 'custom') {
				try {
					const parsed = JSON.parse(state.entry.customJson || '{}');
					if (!parsed || typeof parsed !== 'object' || !parsed['@type']) {
						state.errorMsg = 'Custom JSON-LD must be a valid JSON object containing "@type".';
						render();
						return;
					}
					state.entry.type = 'Custom';
					state.entry.customJson = parsed;
				} catch (err) {
					state.errorMsg = 'Invalid JSON syntax: ' + err.message;
					render();
					return;
				}
			}

			if (typeof opts.onSave === 'function') {
				opts.onSave(state.entry);
			}
			closeModal();
		}

		function renderTemplatesGrid() {
			return el('div', null, [
				el('p', { style: 'margin-top:0;color:#475569;font-size:13px;' }, 'All 20+ Schema types and multiple schemas per post are 100% free and unlocked.'),
				el('div', { className: 'vsa-seo-schema-grid' }, SCHEMA_TYPES.map(function (item) {
					return el('div', { className: 'vsa-seo-schema-tile' }, [
						el('div', null, [
							el('strong', null, item.label),
							el('div', { className: 'vsa-seo-help' }, item.desc)
						]),
						el('button', {
							type: 'button',
							className: 'button button-secondary button-small',
							onClick: function () {
								state.entry = {
									type: item.type,
									fields: item.type === 'FAQPage'
										? { items: [{ question: '', answer: '' }] }
										: (item.type === 'HowTo' ? { steps: [{ name: '', text: '' }] } : {})
								};
								state.mode = 'configure';
								state.errorMsg = '';
								render();
							}
						}, '+ Use')
					]);
				}))
			]);
		}

		function renderFaqBuilder() {
			const items = state.entry.fields.items || [];
			return el('div', null, [
				el('div', { className: 'vsa-seo-field-stack' }, items.map(function (qa, idx) {
					return el('div', { className: 'vsa-seo-repeater-card' }, [
						el('div', { style: 'display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;' }, [
							el('strong', null, 'Question #' + (idx + 1)),
							items.length > 1 ? el('button', {
								type: 'button',
								className: 'button-link-delete',
								onClick: function () {
									state.entry.fields.items.splice(idx, 1);
									render();
								}
							}, 'Remove') : null
						]),
						el('input', {
							type: 'text',
							placeholder: 'Enter FAQ Question',
							value: qa.question || '',
							style: 'margin-bottom:6px;',
							onInput: function (e) { qa.question = e.target.value; }
						}),
						el('textarea', {
							rows: 2,
							placeholder: 'Enter Answer',
							onInput: function (e) { qa.answer = e.target.value; }
						}, qa.answer || '')
					]);
				})),
				el('button', {
					type: 'button',
					className: 'button button-secondary',
					onClick: function () {
						state.entry.fields.items.push({ question: '', answer: '' });
						render();
					}
				}, '+ Add FAQ Item')
			]);
		}

		function renderHowToBuilder() {
			const steps = state.entry.fields.steps || [];
			return el('div', null, [
				el('div', { className: 'vsa-seo-field-stack' }, [
					el('label', null, 'HowTo Title (leave blank for %title%)'),
					el('input', {
						type: 'text',
						value: state.entry.fields.name || '',
						onInput: function (e) { state.entry.fields.name = e.target.value; }
					})
				]),
				el('div', { className: 'vsa-seo-field-stack' }, [
					el('label', null, 'Total Time (ISO 8601, e.g. PT20M)'),
					el('input', {
						type: 'text',
						value: state.entry.fields.totalTime || '',
						onInput: function (e) { state.entry.fields.totalTime = e.target.value; }
					})
				]),
				steps.map(function (st, idx) {
					return el('div', { className: 'vsa-seo-repeater-card' }, [
						el('div', { style: 'display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;' }, [
							el('strong', null, 'Step #' + (idx + 1)),
							steps.length > 1 ? el('button', {
								type: 'button',
								className: 'button-link-delete',
								onClick: function () {
									state.entry.fields.steps.splice(idx, 1);
									render();
								}
							}, 'Remove') : null
						]),
						el('input', {
							type: 'text',
							placeholder: 'Step Title',
							value: st.name || '',
							style: 'margin-bottom:6px;',
							onInput: function (e) { st.name = e.target.value; }
						}),
						el('textarea', {
							rows: 2,
							placeholder: 'Step Instructions',
							onInput: function (e) { st.text = e.target.value; }
						}, st.text || '')
					]);
				}),
				el('button', {
					type: 'button',
					className: 'button button-secondary',
					onClick: function () {
						state.entry.fields.steps.push({ name: '', text: '' });
						render();
					}
				}, '+ Add Step')
			]);
		}

		function renderConfigureForm() {
			const type = state.entry.type;
			const fields = state.entry.fields || {};

			let inner;
			if (type === 'FAQPage') {
				inner = renderFaqBuilder();
			} else if (type === 'HowTo') {
				inner = renderHowToBuilder();
			} else {
				const configs = getFieldConfigs(type);
				inner = el('div', null, configs.map(function (fc) {
					return el('div', { className: 'vsa-seo-field-stack' }, [
						el('label', null, fc.label),
						fc.type === 'textarea'
							? el('textarea', {
								rows: 2,
								onInput: function (e) { fields[fc.key] = e.target.value; }
							}, fields[fc.key] || '')
							: (fc.type === 'select'
								? el('select', {
									onChange: function (e) { fields[fc.key] = e.target.value; }
								}, fc.options.map(function (opt) {
									return el('option', { value: opt, selected: (fields[fc.key] || fc.options[0]) === opt }, opt);
								}))
								: el('input', {
									type: fc.type,
									value: fields[fc.key] || '',
									onInput: function (e) { fields[fc.key] = e.target.value; }
								}))
					]);
				}));
			}

			return el('div', null, [
				el('div', { style: 'display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;' }, [
					el('h3', { style: 'margin:0;' }, 'Configure ' + type + ' Schema'),
					!editingEntry ? el('button', {
						type: 'button',
						className: 'button button-link',
						onClick: function () { state.mode = 'templates'; render(); }
					}, '← Back to Templates') : null
				]),
				inner,
				el('div', { style: 'display:flex;justify-content:flex-end;gap:8px;margin-top:16px;' }, [
					el('button', { type: 'button', className: 'button button-secondary', onClick: closeModal }, 'Cancel'),
					el('button', { type: 'button', className: 'button button-primary', onClick: saveEntry }, 'Save Schema for This Post')
				])
			]);
		}

		function renderCustomForm() {
			const jsonText = typeof state.entry.customJson === 'string'
				? state.entry.customJson
				: JSON.stringify(state.entry.customJson || { '@type': 'Thing', name: '' }, null, 2);

			return el('div', null, [
				el('p', { style: 'margin-top:0;color:#475569;font-size:13px;' }, 'Paste or write any valid Schema.org JSON-LD node containing "@type". It will be merged into this page\'s @graph.'),
				state.errorMsg ? el('div', { style: 'color:#b91c1c;background:#fef2f2;padding:8px;border-radius:6px;margin-bottom:10px;font-size:12px;' }, state.errorMsg) : null,
				el('textarea', {
					rows: 10,
					style: 'width:100%;font-family:ui-monospace,monospace;font-size:12px;',
					onInput: function (e) {
						state.entry.customJson = e.target.value;
						state.errorMsg = '';
					}
				}, jsonText),
				el('div', { style: 'display:flex;justify-content:flex-end;gap:8px;margin-top:14px;' }, [
					el('button', { type: 'button', className: 'button button-secondary', onClick: closeModal }, 'Cancel'),
					el('button', { type: 'button', className: 'button button-primary', onClick: saveEntry }, 'Save Custom Schema')
				])
			]);
		}

		function render() {
			modal.innerHTML = '';

			modal.appendChild(el('div', { className: 'vsa-seo-modal-header' }, [
				el('h2', null, 'Schema Generator (100% Free)'),
				el('button', { type: 'button', className: 'vsa-seo-modal-close', onClick: closeModal, 'aria-label': 'Close' }, '×')
			]));

			if (!editingEntry || state.mode !== 'configure') {
				modal.appendChild(el('div', { className: 'vsa-seo-modal-tabs' }, [
					el('button', {
						type: 'button',
						className: 'vsa-seo-modal-tab' + (state.modalTab === 'templates' ? ' is-active' : ''),
						onClick: function () {
							state.modalTab = 'templates';
							state.mode = 'templates';
							render();
						}
					}, 'Schema Templates'),
					el('button', {
						type: 'button',
						className: 'vsa-seo-modal-tab' + (state.modalTab === 'custom' ? ' is-active' : ''),
						onClick: function () {
							state.modalTab = 'custom';
							state.mode = 'custom';
							if (!state.entry.customJson) {
								state.entry.customJson = JSON.stringify({ '@type': 'EducationalOccupationalCredential', name: '' }, null, 2);
							}
							render();
						}
					}, '+ Custom Schema')
				]));
			}

			const body = el('div', { className: 'vsa-seo-modal-body' });
			if (state.mode === 'configure') {
				body.appendChild(renderConfigureForm());
			} else if (state.mode === 'custom') {
				body.appendChild(renderCustomForm());
			} else {
				body.appendChild(renderTemplatesGrid());
			}

			modal.appendChild(body);
		}

		render();
		document.body.appendChild(backdrop);
	}

	window.VsaSeoSchemaModal = {
		open: open
	};
})(window);
