(function (window) {
	'use strict';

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
				if (c === null || c === undefined || c === false) {
					return;
				}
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

	function open(opts) {
		const existing = document.getElementById('vsa-seo-snippet-modal');
		if (existing) {
			existing.remove();
		}

		const state = {
			tab: opts.initialTab || 'general',
			device: 'desktop',
			socialNet: 'facebook',
			title: opts.title || '',
			description: opts.description || '',
			slug: opts.slug || '',
			social: Object.assign({
				og_title: '',
				og_description: '',
				og_image: '',
				twitter_title: '',
				twitter_description: '',
				twitter_image: '',
				twitter_card_type: 'summary_large_image',
				twitter_use_fb: true
			}, opts.social || {})
		};

		const backdrop = el('div', { id: 'vsa-seo-snippet-modal', className: 'vsa-seo-modal-backdrop' });
		const modal = el('div', { className: 'vsa-seo-modal', role: 'dialog', 'aria-modal': 'true' });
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

		function emitChange() {
			if (typeof opts.onChange === 'function') {
				opts.onChange({
					title: state.title,
					description: state.description,
					slug: state.slug,
					social: Object.assign({}, state.social)
				});
			}
		}

		function meterColor(len, minGood, maxGood) {
			if (len === 0) return 'is-poor';
			if (len >= minGood && len <= maxGood) return 'is-good';
			return 'is-ok';
		}

		function renderBody() {
			modal.innerHTML = '';

			modal.appendChild(el('div', { className: 'vsa-seo-modal-header' }, [
				el('h2', null, 'Preview Snippet Editor'),
				el('button', { type: 'button', className: 'vsa-seo-modal-close', onClick: closeModal, 'aria-label': 'Close' }, '×')
			]));

			modal.appendChild(el('div', { className: 'vsa-seo-modal-tabs' }, [
				el('button', {
					type: 'button',
					className: 'vsa-seo-modal-tab' + (state.tab === 'general' ? ' is-active' : ''),
					onClick: function () { state.tab = 'general'; renderBody(); }
				}, 'General (Google SERP)'),
				el('button', {
					type: 'button',
					className: 'vsa-seo-modal-tab' + (state.tab === 'social' ? ' is-active' : ''),
					onClick: function () { state.tab = 'social'; renderBody(); }
				}, 'Social (Facebook & X)')
			]));

			const body = el('div', { className: 'vsa-seo-modal-body' });

			const ctx = opts.varContext || {};
			const resolvedTitle = window.VsaSeoAnalyzer.resolveVariables(state.title || opts.defaultTitleTemplate || '%title% %sep% %sitename%', ctx);
			const resolvedDesc = window.VsaSeoAnalyzer.resolveVariables(state.description || opts.defaultDescTemplate || '%excerpt%', ctx);
			const displayUrl = (opts.siteUrl || '').replace(/\/$/, '') + '/' + (state.slug || '');

			if (state.tab === 'general') {
				const deviceBar = el('div', { className: 'vsa-seo-social-switch' }, [
					el('button', {
						type: 'button',
						className: state.device === 'desktop' ? 'is-active' : '',
						onClick: function () { state.device = 'desktop'; renderBody(); }
					}, 'Desktop'),
					el('button', {
						type: 'button',
						className: state.device === 'mobile' ? 'is-active' : '',
						onClick: function () { state.device = 'mobile'; renderBody(); }
					}, 'Mobile')
				]);

				const serpCard = el('div', { className: 'vsa-seo-serp-card' + (state.device === 'mobile' ? ' is-mobile' : '') }, [
					el('div', { className: 'vsa-seo-serp-url' }, displayUrl),
					el('div', { className: 'vsa-seo-serp-title' }, resolvedTitle.length > 65 ? resolvedTitle.slice(0, 62) + '...' : resolvedTitle),
					el('div', { className: 'vsa-seo-serp-desc' }, resolvedDesc.length > 160 ? resolvedDesc.slice(0, 157) + '...' : (resolvedDesc || 'Add a meta description to control how search engines summarize this page.'))
				]);

				const titleMeter = el('div', { className: 'vsa-seo-meter' }, [
					el('div', {
						className: 'vsa-seo-meter-fill ' + meterColor(resolvedTitle.length, 30, 60),
						style: 'width:' + Math.min(100, Math.round((resolvedTitle.length / 65) * 100)) + '%'
					})
				]);

				const descMeter = el('div', { className: 'vsa-seo-meter' }, [
					el('div', {
						className: 'vsa-seo-meter-fill ' + meterColor(resolvedDesc.length, 70, 160),
						style: 'width:' + Math.min(100, Math.round((resolvedDesc.length / 160) * 100)) + '%'
					})
				]);

				const varTags = ['%title%', '%sep%', '%sitename%', '%category%', '%currentyear%'];
				const varRow = el('div', { className: 'vsa-seo-var-bar', style: 'margin-bottom:10px;' }, varTags.map(function (tag) {
					return el('button', {
						type: 'button',
						className: 'vsa-seo-var-btn',
						onClick: function () {
							state.title = (state.title ? state.title + ' ' : '') + tag;
							emitChange();
							renderBody();
						}
					}, tag);
				}));

				body.appendChild(deviceBar);
				body.appendChild(serpCard);

				body.appendChild(el('div', { className: 'vsa-seo-field-stack' }, [
					el('label', null, 'SEO Title (' + resolvedTitle.length + ' / 60 chars)'),
					el('input', {
						type: 'text',
						value: state.title,
						placeholder: opts.defaultTitleTemplate || '%title% %sep% %sitename%',
						onInput: function (e) {
							state.title = e.target.value;
							emitChange();
							const cardTitle = modal.querySelector('.vsa-seo-serp-title');
							if (cardTitle) {
								const nextT = window.VsaSeoAnalyzer.resolveVariables(state.title || opts.defaultTitleTemplate || '%title% %sep% %sitename%', ctx);
								cardTitle.textContent = nextT.length > 65 ? nextT.slice(0, 62) + '...' : nextT;
							}
						}
					}),
					titleMeter,
					varRow
				]));

				body.appendChild(el('div', { className: 'vsa-seo-field-stack' }, [
					el('label', null, 'Permalink Slug'),
					el('input', {
						type: 'text',
						value: state.slug,
						onInput: function (e) {
							state.slug = e.target.value.toLowerCase().replace(/\s+/g, '-');
							emitChange();
						}
					})
				]));

				body.appendChild(el('div', { className: 'vsa-seo-field-stack' }, [
					el('label', null, 'Meta Description (' + resolvedDesc.length + ' / 160 chars)'),
					el('textarea', {
						rows: 3,
						placeholder: 'Enter custom meta description...',
						onInput: function (e) {
							state.description = e.target.value;
							emitChange();
							const cardDesc = modal.querySelector('.vsa-seo-serp-desc');
							if (cardDesc) {
								const nextD = window.VsaSeoAnalyzer.resolveVariables(state.description || opts.defaultDescTemplate || '%excerpt%', ctx);
								cardDesc.textContent = nextD.length > 160 ? nextD.slice(0, 157) + '...' : nextD;
							}
						}
					}, state.description),
					descMeter
				]));
			} else {
				const isFb = state.socialNet === 'facebook';
				const imgUrl = isFb
					? (state.social.og_image || opts.featuredImage || opts.defaultSocialImage || '')
					: ((state.social.twitter_use_fb ? state.social.og_image : state.social.twitter_image) || state.social.og_image || opts.featuredImage || opts.defaultSocialImage || '');
				const cardTitle = isFb
					? (state.social.og_title || resolvedTitle)
					: (state.social.twitter_use_fb ? (state.social.og_title || resolvedTitle) : (state.social.twitter_title || resolvedTitle));
				const cardDesc = isFb
					? (state.social.og_description || resolvedDesc)
					: (state.social.twitter_use_fb ? (state.social.og_description || resolvedDesc) : (state.social.twitter_description || resolvedDesc));

				let domain = 'example.com';
				try {
					domain = new URL(opts.siteUrl || window.location.origin).hostname.toUpperCase();
				} catch (e3) {}

				body.appendChild(el('div', { className: 'vsa-seo-social-switch' }, [
					el('button', {
						type: 'button',
						className: isFb ? 'is-active' : '',
						onClick: function () { state.socialNet = 'facebook'; renderBody(); }
					}, 'Facebook'),
					el('button', {
						type: 'button',
						className: !isFb ? 'is-active' : '',
						onClick: function () { state.socialNet = 'twitter'; renderBody(); }
					}, 'X (Twitter)')
				]));

				const previewCard = el('div', { className: 'vsa-seo-social-card' }, [
					isFb ? el('div', { className: 'vsa-seo-fb-top' }, [
						el('span', { className: 'vsa-seo-fb-avatar' }, (ctx.author || 'A').slice(0, 1).toUpperCase()),
						el('div', null, [
							el('strong', null, ctx.author || ctx.siteName || 'Author'),
							el('div', { style: 'font-size:11px;color:#64748b;' }, 'Just now')
						])
					]) : null,
					imgUrl
						? el('img', { src: imgUrl, alt: 'Social preview', className: 'vsa-seo-social-img' })
						: el('div', { className: 'vsa-seo-social-img-empty' }, 'No social image set (using Featured or Default Social Image when available).'),
					el('div', { className: 'vsa-seo-social-meta' }, [
						el('div', { className: 'vsa-seo-social-domain' }, domain),
						el('div', { className: 'vsa-seo-social-title' }, cardTitle),
						el('div', { className: 'vsa-seo-social-desc' }, cardDesc.length > 140 ? cardDesc.slice(0, 137) + '...' : cardDesc)
					])
				]);

				body.appendChild(previewCard);

				if (!isFb) {
					body.appendChild(el('div', { className: 'vsa-seo-field-stack' }, [
						el('label', { className: 'vsa-seo-checkbox-label' }, [
							el('input', {
								type: 'checkbox',
								checked: Boolean(state.social.twitter_use_fb),
								onChange: function (e) {
									state.social.twitter_use_fb = e.target.checked;
									emitChange();
									renderBody();
								}
							}),
							'Use data from Facebook tab'
						])
					]));

					body.appendChild(el('div', { className: 'vsa-seo-field-stack' }, [
						el('label', null, 'X / Twitter Card Type'),
						el('select', {
							onChange: function (e) {
								state.social.twitter_card_type = e.target.value;
								emitChange();
							}
						}, [
							el('option', { value: 'summary_large_image', selected: state.social.twitter_card_type === 'summary_large_image' }, 'Summary Card with Large Image'),
							el('option', { value: 'summary', selected: state.social.twitter_card_type === 'summary' }, 'Summary Card')
						])
					]));
				}

				const imgKey = isFb ? 'og_image' : 'twitter_image';
				const titleKey = isFb ? 'og_title' : 'twitter_title';
				const descKey = isFb ? 'og_description' : 'twitter_description';
				const disabledTw = !isFb && state.social.twitter_use_fb;

				if (!disabledTw) {
					body.appendChild(el('div', { className: 'vsa-seo-field-stack' }, [
						el('label', null, (isFb ? 'Facebook' : 'X / Twitter') + ' Image URL'),
						el('div', { style: 'display:flex;gap:8px;' }, [
							el('input', {
								type: 'url',
								value: state.social[imgKey] || '',
								onInput: function (e) {
									state.social[imgKey] = e.target.value;
									emitChange();
								}
							}),
							el('button', {
								type: 'button',
								className: 'button button-secondary',
								onClick: function () {
									if (!window.wp || !window.wp.media) {
										return;
									}
									const frame = window.wp.media({ title: 'Select Social Image', multiple: false });
									frame.on('select', function () {
										const att = frame.state().get('selection').first().toJSON();
										if (att && att.url) {
											state.social[imgKey] = att.url;
											emitChange();
											renderBody();
										}
									});
									frame.open();
								}
							}, 'Upload Image')
						])
					]));

					body.appendChild(el('div', { className: 'vsa-seo-field-stack' }, [
						el('label', null, (isFb ? 'Facebook' : 'X / Twitter') + ' Title'),
						el('input', {
							type: 'text',
							value: state.social[titleKey] || '',
							placeholder: resolvedTitle,
							onInput: function (e) {
								state.social[titleKey] = e.target.value;
								emitChange();
							}
						})
					]));

					body.appendChild(el('div', { className: 'vsa-seo-field-stack' }, [
						el('label', null, (isFb ? 'Facebook' : 'X / Twitter') + ' Description'),
						el('textarea', {
							rows: 2,
							placeholder: resolvedDesc,
							onInput: function (e) {
								state.social[descKey] = e.target.value;
								emitChange();
							}
						}, state.social[descKey] || '')
					]));
				}
			}

			body.appendChild(el('div', { style: 'display:flex;justify-content:flex-end;margin-top:14px;' }, [
				el('button', { type: 'button', className: 'button button-primary', onClick: closeModal }, 'Done')
			]));

			modal.appendChild(body);
		}

		renderBody();
		document.body.appendChild(backdrop);
	}

	window.VsaSeoPreviewModal = {
		open: open
	};
})(window);
