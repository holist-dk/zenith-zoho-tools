/**
 * Zoho Automation Opportunity Finder — vanilla JS.
 * Analysis stays on the server. This file only collects answers and renders them.
 */
(function () {
	'use strict';

	var cfg = window.zenithZohoAutomationFinder || {};
	var root = document.getElementById('zenith-zoho-automation-finder');
	if (!root) {
		return;
	}

	var panels = {
		describe: root.querySelector('[data-panel="describe"]'),
		questions: root.querySelector('[data-panel="questions"]'),
		result: root.querySelector('[data-panel="result"]'),
		fallback: root.querySelector('[data-panel="fallback"]')
	};

	var form = root.querySelector('.zenith-zoho-automation-finder__form');
	var descriptionInput = root.querySelector('#zenith-zoho-automation-description');
	var questionsMount = root.querySelector('[data-questions]');
	var assessmentProgress = root.querySelector('[data-progress]');
var assessmentStepLabel = root.querySelector('[data-step-label]');
var assessmentProgressBar = root.querySelector('[data-progress-bar]');

	var state = {
		description: '',
		questions: [],
		questionIndex: 0,
		answers: {},
		result: null
	};

	var mainKeys = {
		products: true,
		frequency: true,
		people: true,
		time_per_occurrence: true,
		existing_automation: true
	};

	init();

	function init() {
		if (form) {
			form.addEventListener('submit', onDescribeSubmit);
		}
		root.addEventListener('click', onClick);
		updateJourney(0, false, null);
		track('started');
	}

	function onClick(event) {
		var target = event.target.closest('[data-action]');
		if (!target || !root.contains(target)) {
			return;
		}
		var action = target.getAttribute('data-action');
		if (action === 'example') {
			fillExample(target.getAttribute('data-example') || '');
		} else if (action === 'continue') {
			onContinue();
		} else if (action === 'restart') {
			restart();
		} else if (action === 'book' || action === 'book-fallback') {
			track('booking_clicked', resultContext());
			if (action === 'book' && window.ZenithConsultation) {
				window.ZenithConsultation.openBooking(event, target, root);
			}
		} else if (action === 'back') {
			onBack();
		} else if (action === 'skip') {
			onSkip();
		}
	}

	function fillExample(text) {
		if (!descriptionInput) {
			return;
		}
		descriptionInput.value = text;
		descriptionInput.focus();
	}

	function onDescribeSubmit(event) {
		event.preventDefault();
		clearError('description');
		var value = (descriptionInput.value || '').trim();
		if (value.length < 8) {
			showError('description', t('descriptionError', 'Describe one repetitive task, process, or workflow to continue.'));
			descriptionInput.focus();
			return;
		}
		state.description = value;
		state.answers = {};
		state.questions = [];
		state.questionIndex = 0;
		updateJourney(0, false, null);
		submitDescribe();
	}

	function submitDescribe() {
		setLoading(true);
		post({
			description: state.description,
			phase: 'describe'
		}).then(function (data) {
			setLoading(false);
			handleStep(data);
		}).catch(function () {
			setLoading(false);
			showFallback();
		});
	}

	function onContinue() {
	clearError('questions');

	var question = state.questions[state.questionIndex];
	if (!question) {
		finalize();
		return;
	}

	var answer = readAnswer(question);
	if (answer === null || (Array.isArray(answer) && !answer.length)) {
		showError('questions', t('questionError', 'Please select an option to continue.'));
		return;
	}

	if (question.id === 'process_focus' && answer === 'other') {
		showPanel('describe');
		updateJourney(0, false, null);
		showError('description', t('otherProcess', 'Describe one repetitive process you would like to look at first.'));

		if (descriptionInput) {
			descriptionInput.focus();
		}
		return;
	}

	if (question.id === 'process_focus') {
		var option = (question.options || []).filter(function (item) {
			return item.value === answer;
		})[0];

		if (option && option.fill) {
			state.description = option.fill;

			if (descriptionInput) {
				descriptionInput.value = option.fill;
			}
		}

		state.answers = {};
		state.questions = [];
		state.questionIndex = 0;

		track('question_answered', {
			question: question.id,
			answer: answer
		});

		updateJourney(0, false, null);
		submitDescribe();
		return;
	}

	state.answers[question.id] = answer;

	track('question_answered', {
		question: question.id,
		answer: answer
	});

	advanceQuestion();
}

function onSkip() {
	clearError('questions');

	var question = state.questions[state.questionIndex];

	if (!question || question.id === 'process_focus') {
		return;
	}

	state.answers[question.id] = null;

	track('question_skipped', {
		question: question.id
	});

	advanceQuestion();
}

function onBack() {
	clearError('questions');

	var currentQuestion = state.questions[state.questionIndex];

	// Preserve the current selection before navigating backwards.
	if (currentQuestion && currentQuestion.id !== 'process_focus') {
		var currentAnswer = readAnswer(currentQuestion);

		state.answers[currentQuestion.id] =
			Array.isArray(currentAnswer) && !currentAnswer.length
				? null
				: currentAnswer;
	}

	if (state.questionIndex > 0) {
		state.questionIndex -= 1;
		renderQuestion();
		return;
	}

	showPanel('describe');
	updateJourney(0, false, null);

	if (descriptionInput) {
		descriptionInput.focus();
	}
}

function advanceQuestion() {
	if (state.questionIndex < state.questions.length - 1) {
		state.questionIndex += 1;
		renderQuestion();
		return;
	}

	finalize();
}

	function finalize() {
		setLoading(true);
		post(buildPayload('analyze')).then(function (data) {
			setLoading(false);
			handleStep(data);
		}).catch(function () {
			setLoading(false);
			showFallback();
		});
	}

	function handleStep(data) {
		if (data && data.needs_clarification && data.questions && data.questions.length) {
			state.questions = data.questions;
			state.questionIndex = 0;
			showPanel('questions');
			renderQuestion();
			return;
		}
		if (data && data.opportunities && data.opportunities.length) {
			showResult(data);
			return;
		}
		showFallback();
	}

	function buildPayload(phase) {
		var payload = {
			description: state.description,
			phase: phase,
			clarifications: {}
		};
		Object.keys(state.answers).forEach(function (key) {
			if (mainKeys[key]) {
				payload[key] = state.answers[key];
			} else {
				payload.clarifications[key] = state.answers[key];
			}
		});
		return payload;
	}

	function readAnswer(question) {
		if (!questionsMount) {
			return null;
		}
		if (question.type === 'multi') {
			var checked = questionsMount.querySelectorAll('input[type="checkbox"]:checked');
			var values = [];
			checked.forEach(function (el) {
				values.push(el.value);
			});
			if (values.indexOf('not_sure') !== -1 && values.length > 1) {
				values = values.filter(function (value) {
					return value !== 'not_sure';
				});
			}
			return values;
		}
		var selected = questionsMount.querySelector('input[type="radio"]:checked');
		return selected ? selected.value : null;
	}

	function renderQuestion() {
    var question = state.questions[state.questionIndex];

    if (!question || !questionsMount) {
        return;
    }

    updateAssessmentProgress();
    updateJourney(journeyStepForQuestion(question), false, question);

	var skipButton = root.querySelector('[data-action="skip"]');
	if (skipButton) {
		skipButton.hidden = question.id === 'process_focus';
	}

	questionsMount.innerHTML = '';

	var fieldset = document.createElement('fieldset');
	fieldset.className = 'zenith-zoho-automation-finder__fieldset';

	var legend = document.createElement('legend');
	legend.className = 'zenith-zoho-automation-finder__question-label';
	legend.textContent = question.label || '';
	fieldset.appendChild(legend);

	var options = document.createElement('div');
	options.className = 'zenith-zoho-automation-finder__options';
	options.setAttribute('role', 'group');
	options.setAttribute('aria-label', question.label || '');

	var savedAnswer = state.answers[question.id];

	(question.options || []).forEach(function (opt, index) {
		var id = 'zenith-af-' + question.id + '-' + index;

		var label = document.createElement('label');
		label.className = 'zenith-zoho-automation-finder__option';
		label.setAttribute('for', id);

		var input = document.createElement('input');
		input.className = 'zenith-zoho-automation-finder__option-input';
		input.type = question.type === 'multi' ? 'checkbox' : 'radio';
		input.id = id;
		input.name = question.type === 'multi'
			? 'zenith_af_' + question.id + '[]'
			: 'zenith_af_' + question.id;
		input.value = opt.value;

		if (question.type === 'multi') {
			input.checked = Array.isArray(savedAnswer) &&
				savedAnswer.indexOf(opt.value) !== -1;
		} else {
			input.checked = savedAnswer === opt.value;
		}

		var text = document.createElement('span');
		text.textContent = opt.label || '';

		label.appendChild(input);
		label.appendChild(text);
		options.appendChild(label);
	});

	fieldset.appendChild(options);
	questionsMount.appendChild(fieldset);

	animateIn(questionsMount);

	var first = questionsMount.querySelector('input');
	if (first) {
		first.focus();
	}
}

	function showResult(data) {
		state.result = data;
		updateJourney(3, true, null);
		track('completed', {
			count: data.summary ? data.summary.count : (data.opportunities || []).length
		});
		(data.opportunities || []).forEach(function (item) {
			track('opportunity_detected', {
				category: item.category || '',
				title: item.title || '',
				confidence: item.confidence || ''
			});
		});

		var heading = root.querySelector('[data-result-heading]');
		if (heading) {
			heading.textContent = (data.summary && data.summary.headline) || t('emptyResult', '');
		}
		renderWorkload(data.estimated_monthly_manual_hours);
		renderNotes(data.context_notes || []);
		renderOpportunities(data.opportunities || [], data.highest_opportunity);
		renderServices(data.recommended_services || []);
		var disclaimer = root.querySelector('[data-result-disclaimer]');
		if (disclaimer) {
			disclaimer.textContent = data.disclaimer || '';
		}
		if (window.ZenithConsultation) {
			window.ZenithConsultation.present(root, data.consultation);
		}
		showPanel('result');
		if (heading) {
			heading.focus();
		}
	}

	function renderWorkload(workload) {
		var mount = root.querySelector('[data-result-workload]');
		if (!mount) {
			return;
		}
		mount.innerHTML = '';
		if (!workload || typeof workload.min === 'undefined') {
			mount.hidden = true;
			return;
		}
		mount.hidden = false;
		var title = document.createElement('h3');
		title.className = 'zenith-zoho-automation-finder__section-title';
		title.textContent = t('workloadTitle', 'Estimated manual workload');
		var figure = document.createElement('p');
		figure.className = 'zenith-zoho-automation-finder__workload-figure';
		figure.textContent = t('hoursRange', '~%1$s–%2$s hours/month').replace('%1$s', String(workload.min)).replace('%2$s', String(workload.max));
		var label = document.createElement('p');
		label.className = 'zenith-zoho-automation-finder__fine';
		label.textContent = workload.label || '';
		mount.appendChild(title);
		mount.appendChild(figure);
		mount.appendChild(label);
		if (workload.assumptions && workload.assumptions.length) {
			var list = document.createElement('ul');
			list.className = 'zenith-zoho-automation-finder__assumption-list';
			workload.assumptions.forEach(function (line) {
				var li = document.createElement('li');
				li.className = 'zenith-zoho-automation-finder__assumption';
				li.textContent = line;
				list.appendChild(li);
			});
			mount.appendChild(list);
		}
	}

	function renderNotes(notes) {
		var mount = root.querySelector('[data-result-notes]');
		if (!mount) {
			return;
		}
		mount.innerHTML = '';
		if (!notes.length) {
			mount.hidden = true;
			return;
		}
		mount.hidden = false;
		var list = document.createElement('ul');
		list.className = 'zenith-zoho-automation-finder__note-list';
		notes.forEach(function (note) {
			var li = document.createElement('li');
			li.className = 'zenith-zoho-automation-finder__fine';
			var basis = note.basis === 'inferred' ? t('inferred', 'Inferred from your description') : t('provided', 'From your answers');
			li.textContent = note.label + ': ' + note.value + ' (' + basis + ')';
			list.appendChild(li);
		});
		mount.appendChild(list);
	}

	function renderOpportunities(items, highest) {
		var mount = root.querySelector('[data-result-opportunities]');
		if (!mount) {
			return;
		}
		mount.innerHTML = '';
		var list = document.createElement('ol');
		list.className = 'zenith-zoho-automation-finder__opportunity-list';
		items.forEach(function (item, index) {
			var card = document.createElement('li');
			card.className = 'zenith-zoho-automation-finder__card';
			if (index === 0 || (highest && highest.id === item.id)) {
				card.classList.add('zenith-zoho-automation-finder__card--highest');
			}

			if (index === 0) {
				var kicker = document.createElement('span');
				kicker.className = 'zenith-zoho-automation-finder__kicker';
				kicker.textContent = t('highest', 'Highest apparent automation opportunity');
				card.appendChild(kicker);
			}

			var title = document.createElement('h3');
			title.className = 'zenith-zoho-automation-finder__card-title';
			title.textContent = item.title || '';
			card.appendChild(title);

			var level = document.createElement('p');
			level.className = 'zenith-zoho-automation-finder__card-label zenith-zoho-automation-finder__card-label--' + (item.opportunity_level || 'moderate');
			level.textContent = (item.category_label ? item.category_label + ' · ' : '') + (item.level_label || '');
			card.appendChild(level);

			appendBlock(card, t('currentProcess', 'Current process'), item.current_process);
			if (item.possible_trigger) {
				appendBlock(card, t('possibleTrigger', 'Possible trigger (inferred, not confirmed)'), item.possible_trigger);
			}
			appendList(card, t('potentialApproach', 'Potential approach'), item.potential_approach || []);
			appendBlock(card, t('potentialBenefit', 'Potential benefit'), item.potential_benefit);
			if (item.review_note) {
				var note = document.createElement('p');
				note.className = 'zenith-zoho-automation-finder__fine';
				note.textContent = item.review_note;
				card.appendChild(note);
			}
			if (item.complexity) {
				var complexity = document.createElement('p');
				complexity.className = 'zenith-zoho-automation-finder__meta';
				complexity.textContent = t('complexity', 'Indicative complexity') + ': ' + item.complexity;
				card.appendChild(complexity);
			}
			list.appendChild(card);
		});
		mount.appendChild(list);
	}

	function appendBlock(parent, label, text) {
		if (!text) {
			return;
		}
		var heading = document.createElement('p');
		heading.className = 'zenith-zoho-automation-finder__block-label';
		heading.textContent = label;
		var copy = document.createElement('p');
		copy.className = 'zenith-zoho-automation-finder__block-copy';
		copy.textContent = text;
		parent.appendChild(heading);
		parent.appendChild(copy);
	}

	function appendList(parent, label, items) {
		if (!items.length) {
			return;
		}
		var heading = document.createElement('p');
		heading.className = 'zenith-zoho-automation-finder__block-label';
		heading.textContent = label;
		var list = document.createElement('ul');
		list.className = 'zenith-zoho-automation-finder__approach';
		items.forEach(function (item) {
			var li = document.createElement('li');
			li.textContent = item;
			list.appendChild(li);
		});
		parent.appendChild(heading);
		parent.appendChild(list);
	}

	function renderServices(services) {
		var mount = root.querySelector('[data-result-services]');
		if (!mount) {
			return;
		}
		mount.innerHTML = '';
		if (!services.length) {
			mount.hidden = true;
			return;
		}
		mount.hidden = false;
		var title = document.createElement('h3');
		title.className = 'zenith-zoho-automation-finder__section-title';
		title.textContent = t('servicesTitle', 'Zenith services that may be relevant');
		var list = document.createElement('ul');
		list.className = 'zenith-zoho-automation-finder__service-list';
		services.forEach(function (service) {
			var li = document.createElement('li');
			li.textContent = service;
			list.appendChild(li);
		});
		mount.appendChild(title);
		mount.appendChild(list);
	}

	function showFallback() {
		var msg = root.querySelector('[data-fallback-message]');
		if (msg) {
			msg.textContent = t('fallbackMessage', 'We couldn\'t complete the assessment right now. You can still book a consultation and walk through the process with our team.');
		}
		showPanel('fallback');
	}

	function restart() {
		state.description = '';
		state.questions = [];
		state.questionIndex = 0;
		state.answers = {};
		state.result = null;
		updateJourney(0, false, null);
		if (descriptionInput) {
			descriptionInput.value = '';
		}
		clearError('description');
		clearError('questions');
		showPanel('describe');
		if (descriptionInput) {
			descriptionInput.focus();
		}
	}

	function updateAssessmentProgress() {
    if (!assessmentProgress || !assessmentStepLabel || !assessmentProgressBar) {
        return;
    }

    var total = state.questions.length;

    if (!total) {
        assessmentProgress.setAttribute('aria-valuenow', '0');
        assessmentStepLabel.textContent = '';
        assessmentProgressBar.style.width = '0%';
        return;
    }

    var current = state.questionIndex + 1;
    var percentage = Math.round((current / total) * 100);

    assessmentProgress.setAttribute('aria-valuenow', String(percentage));

    assessmentStepLabel.textContent = t(
        'stepOf',
        'Question %1$s of %2$s'
    )
        .replace('%1$s', String(current))
        .replace('%2$s', String(total));

    assessmentProgressBar.style.width = percentage + '%';
}

	function journeyStepForQuestion(question) {
	var stages = {
		process_focus: 0,
		products: 0,
		accounting_system: 0,
		assignment_method: 0,
		sync_systems: 0,

		frequency: 1,
		time_per_occurrence: 1,
		people: 1,

		existing_automation: 2
	};

	if (!question || !question.id) {
		return 0;
	}

	return Object.prototype.hasOwnProperty.call(stages, question.id)
		? stages[question.id]
		: 0;
}

function updateJourney(activeStep, allComplete, currentQuestion) {
	var items = root.querySelectorAll('[data-journey-step]');

	items.forEach(function (item) {
		var stepIndex = parseInt(item.getAttribute('data-journey-step'), 10);

		if (isNaN(stepIndex)) {
			return;
		}

		var isComplete = !!allComplete || stepIndex < activeStep;
		var isActive = !allComplete && stepIndex === activeStep;

		item.classList.toggle('is-active', isActive);
		item.classList.toggle('is-complete', isComplete);

		if (isActive) {
			item.setAttribute('aria-current', 'step');
		} else {
			item.removeAttribute('aria-current');
		}

		var number = item.querySelector('[data-journey-number]');
		if (number) {
			number.textContent = isComplete ? '✓' : String(stepIndex + 1);
		}

		var progress = item.querySelector('[data-journey-progress]');
		var progressFill = item.querySelector('[data-journey-progress-fill]');

		if (!progress || !progressFill) {
			return;
		}

		var stageQuestions = state.questions.filter(function (question) {
			return journeyStepForQuestion(question) === stepIndex;
		});

		progress.hidden = stageQuestions.length < 2 || (!isActive && !isComplete);

		var percent = 0;

		if (isComplete) {
			percent = 100;
		} else if (isActive && currentQuestion && stageQuestions.length > 1) {
			var questionPosition = stageQuestions.indexOf(currentQuestion);

			if (questionPosition !== -1) {
				percent = Math.round(
					((questionPosition + 1) / stageQuestions.length) * 100
				);
			}
		}

		progressFill.style.width = percent + '%';
	});
}

function animateIn(element) {
	if (!element) {
		return;
	}

	element.classList.remove('zenith-automation-fade-in');

	// Restart the fade animation.
	void element.offsetWidth;

	element.classList.add('zenith-automation-fade-in');
}

	function showPanel(name) {
	Object.keys(panels).forEach(function (key) {
		if (!panels[key]) {
			return;
		}

		panels[key].hidden = key !== name;

		if (key === name) {
			animateIn(panels[key]);
		} else {
			panels[key].classList.remove('zenith-automation-fade-in');
		}
	});

	root.setAttribute('data-state', name);

	if (name === 'result') {
		root.setAttribute('aria-labelledby', 'zenith-zoho-automation-result-heading');
	} else {
		root.setAttribute('aria-labelledby', 'zenith-zoho-automation-heading');
	}
}

	function setLoading(isLoading) {
		root.classList.toggle('is-loading', !!isLoading);
		root.setAttribute('aria-busy', isLoading ? 'true' : 'false');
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

	function post(payload) {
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

	function track(name, params) {
		var prefix = cfg.analyticsPrefix || 'zoho_automation_finder';
		var eventName = name === 'opportunity_detected'
			? 'zoho_automation_opportunity_detected'
			: prefix + '_' + name;
		var payload = params || {};
		try {
			if (typeof window.gtag === 'function') {
				window.gtag('event', eventName, payload);
			}
			if (window.dataLayer && typeof window.dataLayer.push === 'function') {
				window.dataLayer.push(Object.assign({ event: eventName }, payload));
			}
		} catch (err) {
			/* Analytics must never block the assessment. */
		}
	}

	function resultContext() {
		var result = state.result || {};
		var titles = (result.opportunities || []).map(function (item) {
			return item.title || '';
		});
		return {
			count: titles.length,
			opportunities: titles.join(', ')
		};
	}

	function t(key, fallback) {
		if (cfg.i18n && cfg.i18n[key]) {
			return cfg.i18n[key];
		}
		return fallback;
	}
}());
