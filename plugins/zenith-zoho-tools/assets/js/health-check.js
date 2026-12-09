/**
 * Zenith Zoho Health Check — vanilla JS frontend.
 */
(function () {
	'use strict';

	var cfg = window.zenithZohoHealthCheck || {};
	var root = document.getElementById('zenith-zoho-health-check');
	if (!root) {
		return;
	}

	var dimLabels = {
		configuration: 'Configuration',
		automation: 'Automation',
		data_quality: 'Data Quality',
		integrations: 'Integrations',
		reporting: 'Reporting',
		adoption: 'User Adoption',
		scalability: 'Scalability'
	};

	var state = {
		answers: {},
		questions: [],
		index: 0,
		result: null
	};

	var panels = {
		intro: root.querySelector('[data-panel="intro"]'),
		questions: root.querySelector('[data-panel="questions"]'),
		result: root.querySelector('[data-panel="result"]'),
		fallback: root.querySelector('[data-panel="fallback"]')
	};

	var questionsMount = root.querySelector('[data-questions]');
	var stepLabel = root.querySelector('[data-step-label]');
	var progressEl = root.querySelector('[data-progress]');
	var progressBar = root.querySelector('[data-progress-bar]');

	init();

	function init() {
		root.addEventListener('click', onClick);
		root.addEventListener('change', onChange);
	}

	function onClick(event) {
		var target = event.target.closest('[data-action]');
		if (!target || !root.contains(target)) {
			return;
		}
		var action = target.getAttribute('data-action');
		if (action === 'start') {
			start();
		} else if (action === 'continue') {
			onContinue();
		} else if (action === 'restart') {
			restart();
		} else if (action === 'book' || action === 'book-fallback') {
			track('booking_clicked', {
				health_level: state.result && state.result.health_level ? state.result.health_level : null
			});
			if (action === 'book' && window.ZenithConsultation) {
				window.ZenithConsultation.openBooking(event, target, root);
			}
		}
	}

	function onChange(event) {
		if (!event.target.matches('.zenith-zoho-health-check__option-input')) {
			return;
		}
		// Multi: exclusive behave for not_sure vs others.
		var question = state.questions[state.index];
		if (!question || question.type !== 'multi') {
			return;
		}
		if (event.target.value === 'not_sure' && event.target.checked) {
			questionsMount.querySelectorAll('input[type="checkbox"]').forEach(function (el) {
				if (el.value !== 'not_sure') {
					el.checked = false;
				}
			});
		} else if (event.target.checked) {
			var notSure = questionsMount.querySelector('input[value="not_sure"]');
			if (notSure) {
				notSure.checked = false;
			}
		}
	}

	function start() {
		state.answers = {};
		state.index = 0;
		state.result = null;
		state.questions = buildQuestionFlow(cfg.questions || []);
		track('started');
		showPanel('questions');
		renderCurrentQuestion();
	}

	/**
	 * After products answered, rebuild adaptive flow (skip CRM usage if no CRM).
	 */
	function rebuildFlowAfterProducts() {
		var catalog = cfg.questionCatalog || {};
		var products = state.answers.products || [];
		var usesCrm = products.indexOf('crm') !== -1 || products.indexOf('zoho_one') !== -1 || products.indexOf('not_sure') !== -1;

		var order = ['products', 'duration'];
		if (usesCrm) {
			order.push('crm_usage');
		}
		order = order.concat(['automation', 'data_quality', 'integrations', 'reporting', 'adoption', 'challenge']);

		var rebuilt = [];
		order.forEach(function (id) {
			if (catalog[id]) {
				rebuilt.push(catalog[id]);
			}
		});

		// Preserve already answered positions; continue from next unanswered.
		state.questions = rebuilt;
		state.index = 1; // move to duration after products
	}

	function buildQuestionFlow(seed) {
		return seed && seed.length ? seed.slice() : [];
	}

	function onContinue() {
		clearError('questions');
		var question = state.questions[state.index];
		if (!question) {
			submitAssessment();
			return;
		}

		var answer = readAnswer(question);
		if (!isValidAnswer(question, answer)) {
			var msg = question.id === 'products'
				? ((cfg.i18n && cfg.i18n.productsError) || 'Please select at least one Zoho product (or Not sure).')
				: ((cfg.i18n && cfg.i18n.questionError) || 'Please select an option to continue.');
			showError('questions', msg);
			return;
		}

		state.answers[question.id] = answer;
		if (question.allow_detail) {
			var detail = questionsMount.querySelector('[data-challenge-detail]');
			state.answers.challenge_details = detail ? String(detail.value || '').trim() : '';
		}

		track('question_answered', { question: question.id });

		if (question.id === 'products') {
			rebuildFlowAfterProducts();
			renderCurrentQuestion();
			return;
		}

		if (state.index < state.questions.length - 1) {
			state.index += 1;
			renderCurrentQuestion();
			return;
		}

		submitAssessment();
	}

	function isValidAnswer(question, answer) {
		if (question.type === 'multi') {
			return Array.isArray(answer) && answer.length > 0;
		}
		return !!answer;
	}

	function readAnswer(question) {
		if (question.type === 'multi') {
			var values = [];
			questionsMount.querySelectorAll('input[type="checkbox"]:checked').forEach(function (el) {
				values.push(el.value);
			});
			return values;
		}
		var selected = questionsMount.querySelector('input[type="radio"]:checked');
		return selected ? selected.value : null;
	}

	function renderCurrentQuestion() {
		var question = state.questions[state.index];
		if (!question || !questionsMount) {
			return;
		}

		var total = state.questions.length;
		var current = state.index + 1;
		var stepTpl = (cfg.i18n && cfg.i18n.stepOf) || 'Question %1$s of %2$s';
		if (stepLabel) {
			stepLabel.textContent = stepTpl.replace('%1$s', String(current)).replace('%2$s', String(total));
		}
		updateProgress(current, total);

		var layout = question.type === 'multi' || !optionHasHelp(question) ? 'chips' : 'cards';
		var html = '';
		html += '<fieldset class="zenith-zoho-health-check__fieldset">';
		html += '<legend class="zenith-zoho-health-check__question-label">' + escapeHtml(question.label) + '</legend>';
		html += '<div class="zenith-zoho-health-check__options" data-layout="' + layout + '" role="group" aria-label="' + escapeAttr(question.label) + '">';

		(question.options || []).forEach(function (opt, index) {
			var id = 'zenith-hc-' + question.id + '-' + index;
			var inputType = question.type === 'multi' ? 'checkbox' : 'radio';
			var name = 'zenith_hc_' + question.id + (question.type === 'multi' ? '[]' : '');
			html += '<label class="zenith-zoho-health-check__option" for="' + id + '">';
			html += '<input class="zenith-zoho-health-check__option-input" type="' + inputType + '" id="' + id + '" name="' + name + '" value="' + escapeAttr(opt.value) + '" />';
			html += '<span class="zenith-zoho-health-check__option-text">' + escapeHtml(opt.label) + '</span>';
			if (opt.help) {
				html += '<span class="zenith-zoho-health-check__option-help">' + escapeHtml(opt.help) + '</span>';
			}
			html += '</label>';
		});

		html += '</div></fieldset>';

		if (question.allow_detail) {
			html += '<div class="zenith-zoho-health-check__detail">';
			html += '<label class="zenith-zoho-health-check__detail-label" for="zenith-hc-challenge-detail">' +
				escapeHtml(question.detail_label || 'Tell us a little more…') + '</label>';
			html += '<textarea id="zenith-hc-challenge-detail" class="zenith-zoho-health-check__textarea" data-challenge-detail rows="3" maxlength="2000"></textarea>';
			html += '</div>';
		}

		questionsMount.innerHTML = html;

		// Restore previous answer if revisiting.
		restoreAnswer(question);

		var firstInput = questionsMount.querySelector('input');
		if (firstInput) {
			firstInput.focus();
		}
	}

	function optionHasHelp(question) {
		return (question.options || []).some(function (o) {
			return !!o.help;
		});
	}

	function restoreAnswer(question) {
		var existing = state.answers[question.id];
		if (!existing) {
			return;
		}
		if (question.type === 'multi' && Array.isArray(existing)) {
			existing.forEach(function (val) {
				var el = questionsMount.querySelector('input[value="' + cssEscape(val) + '"]');
				if (el) {
					el.checked = true;
				}
			});
		} else {
			var el = questionsMount.querySelector('input[value="' + cssEscape(String(existing)) + '"]');
			if (el) {
				el.checked = true;
			}
		}
		if (question.allow_detail && state.answers.challenge_details) {
			var detail = questionsMount.querySelector('[data-challenge-detail]');
			if (detail) {
				detail.value = state.answers.challenge_details;
			}
		}
	}

	function updateProgress(current, total) {
		var pct = Math.round((current / Math.max(1, total)) * 100);
		if (progressBar) {
			progressBar.style.width = pct + '%';
		}
		if (progressEl) {
			progressEl.setAttribute('aria-valuenow', String(pct));
			progressEl.setAttribute('aria-label', 'Progress ' + pct + ' percent');
		}
	}

	function submitAssessment() {
		setLoading(true);
		requestAssessment(state.answers)
			.then(function (data) {
				setLoading(false);
				showResult(data);
			})
			.catch(function () {
				setLoading(false);
				// Client-side fallback using localized catalog scoring is not fully available;
				// show booking fallback rather than inventing inconsistent scores.
				showFallback();
			});
	}

	function showResult(data) {
		state.result = data;
		track('completed', { health_level: data.health_level });
		track('result_viewed', { health_level: data.health_level });

		var levelEl = root.querySelector('[data-result-level]');
		var summaryEl = root.querySelector('[data-result-summary]');
		var dimsEl = root.querySelector('[data-result-dimensions]');
		var oppEl = root.querySelector('[data-result-opportunities]');
		var discEl = root.querySelector('[data-result-disclaimer]');

		if (levelEl) {
			levelEl.textContent = data.health_label || formatLevel(data.health_level);
		}
		if (summaryEl) {
			summaryEl.textContent = data.summary || '';
		}
		if (discEl) {
			discEl.textContent = data.disclaimer || ((cfg.i18n && cfg.i18n.disclaimer) || '');
		}
		if (window.ZenithConsultation) {
			window.ZenithConsultation.present(root, data.consultation);
		}

		if (dimsEl) {
			dimsEl.innerHTML = '';
			var dims = data.dimensions || {};
			var labels = data.dimension_labels || {};
			Object.keys(dimLabels).forEach(function (key) {
				if (typeof dims[key] === 'undefined') {
					return;
				}
				var score = Number(dims[key]) || 0;
				var row = document.createElement('div');
				row.className = 'zenith-zoho-health-check__dim-row';
				row.innerHTML =
					'<div class="zenith-zoho-health-check__dim-name">' + escapeHtml(dimLabels[key]) + '</div>' +
					'<div class="zenith-zoho-health-check__dim-bar-track" role="img" aria-label="' +
					escapeAttr(dimLabels[key] + ' ' + score + ' out of 100') + '">' +
					'<div class="zenith-zoho-health-check__dim-bar-fill" style="width:' + score + '%"></div></div>' +
					'<div class="zenith-zoho-health-check__dim-status">' + escapeHtml(labels[key] || statusForScore(score)) + '</div>';
				dimsEl.appendChild(row);
			});
		}

		if (oppEl) {
			oppEl.innerHTML = '';
			(data.opportunities || []).forEach(function (opp) {
				var li = document.createElement('li');
				li.className = 'zenith-zoho-health-check__opportunity-item';
				li.innerHTML =
					'<p class="zenith-zoho-health-check__opportunity-title">' + escapeHtml(opp.title || '') + '</p>' +
					'<p class="zenith-zoho-health-check__opportunity-desc">' + escapeHtml(opp.description || '') + '</p>';
				oppEl.appendChild(li);
			});
		}

		showPanel('result');
	}

	function statusForScore(score) {
		if (score >= 80) return 'Strong';
		if (score >= 65) return 'Stable';
		if (score >= 45) return 'Needs Attention';
		return 'Priority Review';
	}

	function formatLevel(level) {
		var map = {
			strong: 'Strong',
			stable: 'Stable',
			needs_attention: 'Needs Attention',
			priority_review: 'Priority Review'
		};
		return map[level] || 'Needs Attention';
	}

	function showFallback() {
		var msg = root.querySelector('[data-fallback-message]');
		if (msg) {
			msg.textContent = (cfg.i18n && cfg.i18n.fallbackMessage) ||
				'We couldn\'t complete the assessment right now. You can still book a consultation to discuss your Zoho setup with our team.';
		}
		showPanel('fallback');
	}

	function restart() {
		state.answers = {};
		state.questions = [];
		state.index = 0;
		state.result = null;
		clearError('questions');
		showPanel('intro');
	}

	function showPanel(name) {
		Object.keys(panels).forEach(function (key) {
			if (!panels[key]) return;
			panels[key].hidden = key !== name;
		});
		root.setAttribute('data-state', name);
	}

	function setLoading(isLoading) {
		root.classList.toggle('is-loading', !!isLoading);
		root.querySelectorAll('button, textarea, input').forEach(function (el) {
			if (el.getAttribute('data-action') === 'restart') return;
			el.disabled = !!isLoading;
		});
	}

	function showError(key, message) {
		var el = root.querySelector('[data-error-for="' + key + '"]');
		if (!el) return;
		el.hidden = false;
		el.textContent = message;
	}

	function clearError(key) {
		var el = root.querySelector('[data-error-for="' + key + '"]');
		if (!el) return;
		el.hidden = true;
		el.textContent = '';
	}

	function requestAssessment(payload) {
		if (window.ZenithConsultation) {
			payload = window.ZenithConsultation.withReference(payload);
		}
		if (!cfg.restUrl) {
			return Promise.reject(new Error('missing rest url'));
		}
		return fetch(cfg.restUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': cfg.restNonce || ''
			},
			body: JSON.stringify(payload)
		}).then(function (response) {
			return response.json().then(function (body) {
				if (!response.ok) {
					throw new Error((body && body.message) || 'Request failed');
				}
				return body;
			});
		});
	}

	function track(suffix, payload) {
		var prefix = cfg.analyticsPrefix || 'zoho_health_check';
		var eventName = prefix + '_' + suffix;
		var data = payload || {};
		try {
			if (typeof window.gtag === 'function') {
				window.gtag('event', eventName, data);
			} else if (window.dataLayer && Array.isArray(window.dataLayer)) {
				window.dataLayer.push(Object.assign({ event: eventName }, data));
			}
		} catch (e) {
			// no-op
		}
	}

	function escapeHtml(str) {
		return String(str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#39;');
	}

	function escapeAttr(str) {
		return escapeHtml(str);
	}

	function cssEscape(str) {
		// Minimal escape for attribute selectors with simple keys.
		return String(str).replace(/\\/g, '\\\\').replace(/"/g, '\\"');
	}
})();
