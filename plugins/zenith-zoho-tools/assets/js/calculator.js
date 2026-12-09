/**
 * Zenith Zoho Calculator — vanilla JS frontend.
 *
 * Pricing comes from localized PHP config / REST. Complexity scores stay internal.
 */
(function () {
	'use strict';

	var cfg = window.zenithZohoCalculator || {};
	var root = document.getElementById('zenith-zoho-calculator');
	if (!root) {
		return;
	}

	var state = {
		requirements: '',
		answers: {},
		questions: [],
		questionIndex: 0,
		result: null
	};

	var panels = {
		requirements: root.querySelector('[data-panel="requirements"]'),
		questions: root.querySelector('[data-panel="questions"]'),
		result: root.querySelector('[data-panel="result"]'),
		fallback: root.querySelector('[data-panel="fallback"]')
	};

	var form = root.querySelector('.zenith-zoho-calculator__form');
	var requirementsInput = root.querySelector('#zenith-zoho-requirements');
	var questionsMount = root.querySelector('[data-questions]');
	var stepLabel = root.querySelector('[data-step-label]');

	init();

	function init() {
		if (form) {
			form.addEventListener('submit', onRequirementsSubmit);
		}

		root.addEventListener('click', onClick);
		track('started');
	}

	function onClick(event) {
		var target = event.target.closest('[data-action]');
		if (!target || !root.contains(target)) {
			return;
		}

		var action = target.getAttribute('data-action');

		if (action === 'continue-questions') {
			onQuestionsContinue();
		} else if (action === 'restart') {
			restart();
		} else if (action === 'book' || action === 'book-fallback') {
			track('booking_clicked', {
				plan: state.result && state.result.plan ? state.result.plan.key : null
			});
			if (action === 'book' && window.ZenithConsultation) {
				window.ZenithConsultation.openBooking(event, target, root);
			}
		}
	}

	function onRequirementsSubmit(event) {
		event.preventDefault();
		clearError('requirements');

		var value = (requirementsInput.value || '').trim();
		if (value.length < 8) {
			showError('requirements', (cfg.i18n && cfg.i18n.requirementsError) || 'Please briefly describe what you want to accomplish.');
			requirementsInput.focus();
			return;
		}

		state.requirements = value;
		state.answers = {};
		state.questions = [];
		state.questionIndex = 0;

		setLoading(true);
		requestEstimate({ requirements: value, phase: 'clarify' })
			.then(function (data) {
				setLoading(false);
				if (data.needs_clarification && data.questions && data.questions.length) {
					state.questions = data.questions;
					state.questionIndex = 0;
					showPanel('questions');
					renderCurrentQuestion();
					track('question_answered', { phase: 'started_questions', count: data.questions.length });
				} else {
					showResult(data);
				}
			})
			.catch(function () {
				setLoading(false);
				// Client-side fallback when REST fails.
				var local = clientEstimate({ requirements: value });
				if (local.needs_clarification && local.questions && local.questions.length) {
					state.questions = local.questions;
					state.questionIndex = 0;
					showPanel('questions');
					renderCurrentQuestion();
				} else if (local.plan) {
					showResult(local);
				} else {
					showFallback();
				}
			});
	}

	function onQuestionsContinue() {
		clearError('questions');
		var question = state.questions[state.questionIndex];
		if (!question) {
			finalizeEstimate();
			return;
		}

		var answer = readAnswer(question);
		if (answer === null || (Array.isArray(answer) && !answer.length)) {
			showError('questions', (cfg.i18n && cfg.i18n.questionError) || 'Please select an option to continue.');
			return;
		}

		state.answers[question.id] = answer;
		track('question_answered', { question: question.id, answer: answer });

		if (state.questionIndex < state.questions.length - 1) {
			state.questionIndex += 1;
			renderCurrentQuestion();
			return;
		}

		finalizeEstimate();
	}

	function finalizeEstimate() {
		var payload = buildPayload();
		setLoading(true);

		requestEstimate(payload)
			.then(function (data) {
				setLoading(false);
				if (data.needs_clarification && data.questions && data.questions.length) {
					// Additional questions from analyzer (rare once answers exist).
					state.questions = data.questions;
					state.questionIndex = 0;
					showPanel('questions');
					renderCurrentQuestion();
					return;
				}
				showResult(data);
			})
			.catch(function () {
				setLoading(false);
				var local = clientEstimate(payload);
				if (local.plan) {
					showResult(local);
				} else {
					showFallback();
				}
			});
	}

	function buildPayload() {
		var payload = {
			requirements: state.requirements,
			phase: 'estimate'
		};

		Object.keys(state.answers).forEach(function (key) {
			payload[key] = state.answers[key];
		});

		return payload;
	}

	function readAnswer(question) {
		if (question.type === 'multi') {
			var checked = questionsMount.querySelectorAll('input[type="checkbox"]:checked');
			var values = [];
			checked.forEach(function (el) {
				values.push(el.value);
			});
			return values;
		}

		var selected = questionsMount.querySelector('input[type="radio"]:checked');
		return selected ? selected.value : null;
	}

	function renderCurrentQuestion() {
		var question = state.questions[state.questionIndex];
		if (!question || !questionsMount) {
			return;
		}

		var total = state.questions.length;
		var current = state.questionIndex + 1;
		var stepTpl = (cfg.i18n && cfg.i18n.stepOf) || 'Step %1$s of %2$s';
		if (stepLabel) {
			stepLabel.textContent = stepTpl.replace('%1$s', String(current)).replace('%2$s', String(total));
		}

		var html = '';
		html += '<fieldset class="zenith-zoho-calculator__fieldset">';
		html += '<legend class="zenith-zoho-calculator__question-label">' + escapeHtml(question.label) + '</legend>';
		html += '<div class="zenith-zoho-calculator__options" role="group" aria-label="' + escapeAttr(question.label) + '">';

		(question.options || []).forEach(function (opt, index) {
			var id = 'zenith-q-' + question.id + '-' + index;
			var inputType = question.type === 'multi' ? 'checkbox' : 'radio';
			var name = question.type === 'multi' ? 'zenith_' + question.id + '[]' : 'zenith_' + question.id;

			html += '<label class="zenith-zoho-calculator__option" for="' + id + '">';
			html += '<input class="zenith-zoho-calculator__option-input" type="' + inputType + '" id="' + id + '" name="' + name + '" value="' + escapeAttr(opt.value) + '" />';
			html += '<span class="zenith-zoho-calculator__option-text">' + escapeHtml(opt.label) + '</span>';
			html += '</label>';
		});

		html += '</div></fieldset>';
		questionsMount.innerHTML = html;

		var firstInput = questionsMount.querySelector('input');
		if (firstInput) {
			firstInput.focus();
		}
	}

	function showResult(data) {
		state.result = data;
		track('completed', { plan: data.plan && data.plan.key });
		track('result_viewed', { plan: data.plan && data.plan.key });

		var plan = data.plan || {};
		var i18n = cfg.i18n || {};

		var planEl = root.querySelector('[data-result-plan]');
		var priceEl = root.querySelector('[data-result-price]');
		var hoursEl = root.querySelector('[data-result-hours]');
		var signalsEl = root.querySelector('[data-result-signals]');
		var explanationEl = root.querySelector('[data-result-explanation]');

		if (planEl) {
			planEl.textContent = plan.name || '';
		}

		if (priceEl) {
			if (plan.price === null || typeof plan.price === 'undefined') {
				priceEl.textContent = i18n.customPricing || 'Custom pricing';
			} else {
				priceEl.textContent = formatMoney(plan.price) + ' ' + (i18n.perMonth || '/ month');
			}
		}

		if (hoursEl) {
			if (plan.hours === null || typeof plan.hours === 'undefined') {
				hoursEl.textContent = i18n.hoursCustom || 'Custom hours (50+/month)';
			} else {
				var hoursTpl = i18n.hoursApprox || 'Approximately %s hours/month';
				hoursEl.textContent = hoursTpl.replace('%s', String(plan.hours));
			}
		}

		if (signalsEl) {
			signalsEl.innerHTML = '';
			(data.signals || []).slice(0, 6).forEach(function (signal) {
				var li = document.createElement('li');
				li.className = 'zenith-zoho-calculator__signal';
				li.textContent = signal;
				signalsEl.appendChild(li);
			});
		}

		if (explanationEl) {
			explanationEl.textContent = data.explanation || '';
		}
		if (window.ZenithConsultation) {
			window.ZenithConsultation.present(root, data.consultation);
		}

		showPanel('result');
	}

	function showFallback() {
		var msg = root.querySelector('[data-fallback-message]');
		if (msg) {
			msg.textContent = (cfg.i18n && cfg.i18n.fallbackMessage) ||
				'We couldn\'t complete the estimate right now. You can still book a consultation and discuss your requirements with our team.';
		}
		showPanel('fallback');
	}

	function restart() {
		state.requirements = '';
		state.answers = {};
		state.questions = [];
		state.questionIndex = 0;
		state.result = null;

		if (requirementsInput) {
			requirementsInput.value = '';
		}
		clearError('requirements');
		clearError('questions');
		showPanel('requirements');
		if (requirementsInput) {
			requirementsInput.focus();
		}
	}

	function showPanel(name) {
		Object.keys(panels).forEach(function (key) {
			if (!panels[key]) {
				return;
			}
			if (key === name) {
				panels[key].hidden = false;
			} else {
				panels[key].hidden = true;
			}
		});
		root.setAttribute('data-state', name);
	}

	function setLoading(isLoading) {
		root.classList.toggle('is-loading', !!isLoading);
		root.querySelectorAll('button, textarea, input').forEach(function (el) {
			if (el.getAttribute('data-action') === 'restart') {
				return;
			}
			el.disabled = !!isLoading;
		});
	}

	function showError(key, message) {
		var el = root.querySelector('[data-error-for="' + key + '"]');
		if (!el) {
			return;
		}
		el.hidden = false;
		el.textContent = message;
		el.setAttribute('role', 'alert');
	}

	function clearError(key) {
		var el = root.querySelector('[data-error-for="' + key + '"]');
		if (!el) {
			return;
		}
		el.hidden = true;
		el.textContent = '';
	}

	function requestEstimate(payload) {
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

	/**
	 * Lightweight client-side fallback mirroring PHP scoring.
	 * Answers replace overlapping text categories to avoid double-counting.
	 * Uses localized plan hours/prices — never invents pricing.
	 */
	function clientEstimate(input) {
		var text = String(input.requirements || '').toLowerCase();
		var score = 10;
		var hours = 16;
		var signals = [];
		var apps = input.applications || [];
		var custom = input.customization;
		var hasAppAnswers = apps.length > 0;
		var hasCustom = !!custom;
		var hasInteg = typeof input.integration !== 'undefined' && input.integration !== null && input.integration !== '';
		var users = input.users;

		function bump(s, h, label) {
			score += s;
			hours += h;
			if (label && signals.indexOf(label) === -1) {
				signals.push(label);
			}
		}

		var detected = {
			crm: /crm|sales process|sales pipeline/.test(text),
			books: /books|accounting|invoic/.test(text),
			creator: /creator|custom app/.test(text),
			desk: /desk|helpdesk|ticketing/.test(text),
			campaigns: /campaign/.test(text),
			zoho_one: /zoho one|multiple zoho|zoho ecosystem/.test(text),
			automation: /automat|workflow/.test(text),
			deluge: /deluge|custom function/.test(text),
			integration: /integrat|api|webhook/.test(text),
			migration: /migrat|data import/.test(text),
			website: /website|ecommerce|e-commerce|wordpress|shopify/.test(text),
			messaging: /whatsapp|sms/.test(text),
			reporting: /report|dashboard|analytics/.test(text),
			portal: /portal/.test(text),
			multi_department: /multiple department|multi department|company-wide|company wide/.test(text),
			implementation: /implement|onboard|set up|setup/.test(text),
			support: /ongoing support|maintenance/.test(text),
			custom_development: /custom develop|build an app/.test(text)
		};

		if (hasAppAnswers) {
			var appMap = {
				crm: [6, 6, 'CRM customization'],
				books: [7, 8, 'Zoho Books'],
				creator: [14, 16, 'Custom application'],
				desk: [6, 7, 'Zoho Desk'],
				campaigns: [5, 5, 'Campaigns'],
				zoho_one: [16, 18, 'Zoho One'],
				other: [4, 4, 'Additional Zoho apps']
			};
			var counted = 0;
			apps.forEach(function (app) {
				if (app === 'not_sure') {
					bump(3, 3);
					return;
				}
				if (appMap[app]) {
					bump(appMap[app][0], appMap[app][1], appMap[app][2]);
					counted += 1;
				}
			});
			if (counted >= 3) bump(8, 8, 'Multiple Zoho applications');
		} else {
			if (detected.crm) bump(6, 6, 'CRM customization');
			if (detected.books) bump(7, 8, 'Zoho Books');
			if (detected.creator) bump(14, 16, 'Custom application');
			if (detected.desk) bump(6, 7, 'Zoho Desk');
			if (detected.campaigns) bump(5, 5, 'Campaigns');
			if (detected.zoho_one) bump(16, 18, 'Zoho One');
			var textAppCount = [detected.crm, detected.books, detected.creator, detected.desk, detected.campaigns, detected.zoho_one].filter(Boolean).length;
			if (textAppCount >= 3) bump(8, 8, 'Multiple Zoho applications');
		}

		if (hasCustom) {
			if (custom === 'configuration') bump(4, 4, 'Configuration and setup');
			if (custom === 'automation') bump(8, 8, 'Automation');
			if (custom === 'deluge') bump(14, 14, 'Deluge / custom functions');
			if (custom === 'integrations') bump(12, 12, 'Advanced integrations');
			if (custom === 'custom_app') bump(16, 18, 'Custom application development');
			if (custom === 'not_sure') bump(5, 5, 'Consultation scoping');
		} else if (detected.deluge || detected.custom_development) {
			bump(14, 14, detected.deluge ? 'Deluge / custom functions' : 'Custom development');
		} else if (detected.automation) {
			bump(8, 8, 'Automation');
		} else if (detected.implementation) {
			bump(4, 4, 'Configuration and setup');
		}

		if (hasInteg) {
			if (input.integration === true || input.integration === 'yes') {
				bump(10, 10, 'Integration');
				if (detected.website) bump(3, 4, 'Website connection');
				if (detected.messaging) bump(3, 3, 'Messaging integration');
			} else if (input.integration === 'not_sure') {
				bump(3, 3);
			}
		} else {
			if (detected.integration) bump(10, 10, 'API integration');
			if (detected.website) bump(5, 5, 'Website connection');
			if (detected.messaging) bump(5, 4, 'Messaging integration');
		}

		if (detected.migration) bump(10, 12, 'Data migration');
		if (detected.reporting) bump(4, 4, 'Reporting & analytics');
		if (detected.portal) bump(10, 10, 'Portal development');
		if (detected.multi_department) bump(12, 14, 'Multi-department rollout');
		if (detected.implementation && (detected.zoho_one || (hasAppAnswers && apps.length >= 2))) {
			bump(6, 8, 'Implementation');
		}
		if (detected.support) bump(3, 4, 'Ongoing support');

		if (users === '6-20') bump(3, 3);
		if (users === '21-50') bump(6, 6);
		if (users === '51-100') bump(10, 10, 'Larger user base');
		if (users === '100+') bump(14, 14, 'Larger user base');

		var hasAnswers = hasAppAnswers || hasCustom || hasInteg || !!users;
		if (!hasAnswers) {
			return {
				needs_clarification: true,
				questions: pickClientQuestions(text),
				signals: signals
			};
		}

		var planKey = mapHoursToPlan(hours, score);
		var plans = cfg.plans || {};
		var plan = plans[planKey] || plans.starter || { name: 'Starter', price: 750, hours: 24 };

		return {
			needs_clarification: false,
			plan: {
				key: planKey,
				name: plan.name,
				price: plan.price,
				hours: plan.hours
			},
			signals: signals.length ? signals : ['Zoho consulting'],
			estimated: true,
			explanation: buildClientExplanation(planKey, plan, signals)
		};
	}

	function pickClientQuestions(text) {
		var catalog = {
			applications: {
				id: 'applications',
				type: 'multi',
				label: 'Which Zoho applications are involved?',
				options: [
					{ value: 'crm', label: 'Zoho CRM' },
					{ value: 'books', label: 'Zoho Books' },
					{ value: 'creator', label: 'Zoho Creator' },
					{ value: 'desk', label: 'Zoho Desk' },
					{ value: 'campaigns', label: 'Zoho Campaigns' },
					{ value: 'zoho_one', label: 'Zoho One / Multiple Zoho apps' },
					{ value: 'other', label: 'Other' },
					{ value: 'not_sure', label: 'Not sure' }
				]
			},
			customization: {
				id: 'customization',
				type: 'single',
				label: 'What level of customization do you need?',
				options: [
					{ value: 'configuration', label: 'Configuration and setup' },
					{ value: 'automation', label: 'Automation and workflows' },
					{ value: 'deluge', label: 'Custom functions / Deluge' },
					{ value: 'integrations', label: 'Advanced integrations' },
					{ value: 'custom_app', label: 'Custom application development' },
					{ value: 'not_sure', label: 'Not sure' }
				]
			},
			integration: {
				id: 'integration',
				type: 'single',
				label: 'Do you need to connect Zoho with other systems?',
				options: [
					{ value: 'yes', label: 'Yes' },
					{ value: 'no', label: 'No' },
					{ value: 'not_sure', label: 'Not sure' }
				]
			},
			users: {
				id: 'users',
				type: 'single',
				label: 'Approximately how many users will use the system?',
				options: [
					{ value: '1-5', label: '1–5' },
					{ value: '6-20', label: '6–20' },
					{ value: '21-50', label: '21–50' },
					{ value: '51-100', label: '51–100' },
					{ value: '100+', label: '100+' }
				]
			}
		};

		var questions = [];
		var hasApp = /crm|books|creator|desk|campaign|zoho one/.test(text);
		if (!hasApp) {
			questions.push(catalog.applications);
		}
		var hasDepth = /automat|workflow|deluge|custom function|integrat|api|custom app/.test(text);
		if (!hasDepth) {
			questions.push(catalog.customization);
		} else if (!/integrat|api|website|whatsapp/.test(text)) {
			questions.push(catalog.integration);
		}
		if (questions.length < 2 || /zoho one|department|implement/.test(text)) {
			questions.push(catalog.users);
		}
		if (!questions.length) {
			questions.push(catalog.customization);
		}
		return questions.slice(0, 3);
	}

	function mapHoursToPlan(hours, score) {
		var plans = cfg.plans || {};
		var starterH = (plans.starter && plans.starter.hours) || 24;
		var basicH = (plans.basic && plans.basic.hours) || 40;
		var standardH = (plans.standard && plans.standard.hours) || 60;
		var premiumH = (plans.premium && plans.premium.hours) || 100;

		if (hours > premiumH || score >= 110) return 'enterprise';
		if (hours <= starterH && score < 35) return 'starter';
		if (hours <= basicH && score < 55) return 'basic';
		if (hours <= standardH && score < 80) return 'standard';
		if (hours <= premiumH) return 'premium';
		return 'enterprise';
	}

	function buildClientExplanation(key, plan, signals) {
		var top = (signals || []).slice(0, 3);
		var joined = '';
		if (top.length === 1) joined = top[0];
		else if (top.length === 2) joined = top[0] + ' and ' + top[1];
		else if (top.length >= 3) joined = top[0] + ', ' + top[1] + ' and ' + top[2];
		joined = joined.toLowerCase();

		if (key === 'enterprise') {
			return 'Your requirements appear to involve a larger or more specialised engagement' +
				(joined ? ' spanning ' + joined : '') +
				'. The Enterprise plan is recommended when the workload is beyond the defined monthly plans or needs a custom engagement. Estimated based on the information provided.';
		}

		return 'Your requirements appear to involve ' +
			(joined || 'ongoing Zoho consulting work') +
			'. The ' + (plan.name || key) + ' plan provides approximately ' +
			(plan.hours || '') +
			' consulting hours per month for this level of work. Estimated based on the information provided.';
	}

	function formatMoney(amount) {
		var n = Number(amount);
		if (isNaN(n)) {
			return '';
		}
		return '$' + n.toLocaleString('en-US');
	}

	function track(suffix, payload) {
		var prefix = cfg.analyticsPrefix || 'zoho_calculator';
		var eventName = prefix + '_' + suffix;
		var data = payload || {};

		try {
			if (typeof window.gtag === 'function') {
				window.gtag('event', eventName, data);
			} else if (window.dataLayer && Array.isArray(window.dataLayer)) {
				window.dataLayer.push(Object.assign({ event: eventName }, data));
			}
		} catch (e) {
			// Never break UX for analytics.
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
})();
