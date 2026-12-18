/**
 * Zenith Zoho Integration Finder.
 * State: intro → analyzing → question → analyzing → result | error.
 * Assessment text comes from the REST API. Scores stay on the server.
 */
(function () {
	'use strict';

	var cfg = window.zenithZohoIntegrationFinder || {};
	var root = document.getElementById('zenith-zoho-integration-finder');
	if (!root) {
		return;
	}

	var state = {
		name: 'intro',
		description: '',
		answers: {},
		otherText: {},
		questions: [],
		index: 0,
		detected: null,
		result: null,
		lastPhase: 'analyze',
		questionHasRendered: false
	};

	var panels = {
		intro: root.querySelector('[data-panel="intro"]'),
		analyzing: root.querySelector('[data-panel="analyzing"]'),
		question: root.querySelector('[data-panel="question"]'),
		result: root.querySelector('[data-panel="result"]'),
		error: root.querySelector('[data-panel="error"]')
	};

	var form = root.querySelector('.zenith-zoho-integration-finder__form');
	var descriptionInput = root.querySelector('#zenith-zoho-integration-description');
	var questionsMount = root.querySelector('[data-questions]');

	var assessmentProgress = root.querySelector('[data-progress]');
	var assessmentStepLabel = root.querySelector('[data-step-label]');
	var assessmentProgressBar = root.querySelector('[data-progress-bar]');

	var continueBtn = root.querySelector('[data-action="continue"]');
	var loadingDetail = root.querySelector('[data-loading-detail]');
	var resultMount = root.querySelector('[data-result]');
	var loadingTimer = null;

	init();

	function init() {
		if (form) {
			form.addEventListener('submit', onSubmit);
		}
		root.addEventListener('click', onClick);
		root.addEventListener('change', onChange);
		updateJourney(0);
		track('started', {});
	}

	function onClick(event) {
		var target = event.target.closest('[data-action]');
		if (!target || !root.contains(target)) {
			return;
		}
		var action = target.getAttribute('data-action');
		if (action === 'example') {
			applyExample(target);
		} else if (action === 'continue') {
			onContinue(false);
		} else if (action === 'skip') {
			onContinue(true);
		} else if (action === 'back') {
			onBack();
		} else if (action === 'restart') {
			restart();
		} else if (action === 'retry') {
			retry();
		} else if (action === 'book') {
			track('booking_clicked', resultMeta());
			if (window.ZenithConsultation) {
				window.ZenithConsultation.openBooking(event, target, root);
			}
		}
	}

	function onChange(event) {
		if (!event.target.classList.contains('zenith-zoho-integration-finder__option-input')) {
			return;
		}
		var question = currentQuestion();
		if (!question || question.type !== 'multi') {
			toggleOtherField(question);
			return;
		}
		var exclusive = question.exclusive || [];
		var value = event.target.value;
		if (event.target.checked && exclusive.indexOf(value) !== -1) {
			questionsMount.querySelectorAll('input[type="checkbox"]').forEach(function (el) {
				if (el.value !== value) {
					el.checked = false;
				}
			});
		} else if (event.target.checked) {
			exclusive.forEach(function (name) {
				var el = questionsMount.querySelector('input[value="' + cssEscape(name) + '"]');
				if (el) {
					el.checked = false;
				}
			});
		}
		toggleOtherField(question);
	}

	function onSubmit(event) {
		event.preventDefault();
		clearError('description');
		var value = (descriptionInput.value || '').trim();
		if (value.length < 8) {
			showError('description', text('descriptionError', 'Describe what you want to connect. A sentence or two is enough.'));
			descriptionInput.focus();
			return;
		}
		state.description = value;
		state.answers = {};
		state.otherText = {};
		state.questions = [];
		state.index = 0;
		state.result = null;
		state.questionHasRendered = false;
		updateJourney(0);
		request('analyze');
	}

	function applyExample(button) {
		var exampleText = button.getAttribute('data-example-text') || '';
		var exampleId = button.getAttribute('data-example-id') || '';
		if (descriptionInput) {
			descriptionInput.value = exampleText;
			descriptionInput.focus();
		}
		track('example_clicked', { example: exampleId });
	}

	function onContinue(skipped) {
		var question = currentQuestion();
		if (!question) {
			request('assess');
			return;
		}
		if (skipped) {
			state.answers[question.id] = null;
			track('question_answered', { question: question.id, skipped: true });
		} else {
			var answer = readAnswer(question);
			var empty = answer === null || (Array.isArray(answer) && !answer.length);
			if (empty) {
				state.answers[question.id] = null;
				track('question_answered', { question: question.id, skipped: true });
			} else {
				state.answers[question.id] = answer;
				rememberOther(question);
				track('question_answered', answerMeta(question, answer));
			}
		}
		var visible = visibleQuestions();
		if (state.index < visible.length - 1) {
			state.index += 1;
			renderQuestion();
			return;
		}
		request('assess');
	}

	function onBack() {
		if (state.index <= 0) {
			updateJourney(0);
			showPanel('intro');
			if (descriptionInput) {
				descriptionInput.focus();
			}
			return;
		}
		state.index -= 1;
		renderQuestion();
	}

	function request(phase) {
    state.lastPhase = phase;

    if (phase === 'assess') {
        updateJourney(3);
    }

    showPanel('analyzing');
		startLoading();
		post({
			description: state.description,
			answers: payloadAnswers(),
			phase: phase
		}).then(function (data) {
			stopLoading();
			if (data.phase === 'questions' && data.questions && data.questions.length && phase !== 'assess') {
				state.questions = data.questions;
				state.detected = data.detected || null;
				state.index = 0;
				state.questionHasRendered = false;
				showPanel('question');
				renderQuestion();
				return;
			}
			if (data.assessment) {
				showResult(data);
				return;
			}
			showPanel('error');
		}).catch(function () {
			stopLoading();
			showPanel('error');
		});
	}

	function retry() {
		request(state.lastPhase || 'analyze');
	}

	function restart() {
		state.name = 'intro';
		state.answers = {};
		state.otherText = {};
		state.questions = [];
		state.index = 0;
		state.result = null;
		state.questionHasRendered = false;
		state.detected = null;
		updateJourney(0);
		if (descriptionInput) {
			descriptionInput.value = '';
		}
		if (resultMount) {
			resultMount.innerHTML = '';
		}
		clearError('description');
		showPanel('intro');
		track('restarted', {});
		if (descriptionInput) {
			descriptionInput.focus();
		}
	}

	function visibleQuestions() {
		return state.questions.filter(isVisible);
	}

	function isVisible(question) {
		if (!question || !question.show_if) {
			return true;
		}
		var current = state.answers[question.show_if.id];
		if (current == null || current === '') {
			return false;
		}
		var allowed = question.show_if.in || [];
		return allowed.indexOf(current) !== -1;
	}

	function currentQuestion() {
		var visible = visibleQuestions();
		return visible[state.index] || null;
	}

	function renderQuestion() {
		var question = currentQuestion();
		if (!question || !questionsMount) {
			request('assess');
			return;
		}

		updateJourney(journeyStepForQuestion(question), false, question);

		updateAssessmentProgress();
		if (continueBtn) {
			var last = state.index >= visibleQuestions().length - 1 && !hasPendingBranch();
			continueBtn.textContent = last ? text('analyze', 'Analyze Integration') : text('continue', 'Continue');
		}

		var options = optionsFor(question);
		var inputType = question.type === 'multi' ? 'checkbox' : 'radio';
		var html = '<fieldset class="zenith-zoho-integration-finder__fieldset">';
		html += '<legend class="zenith-zoho-integration-finder__question-label">' + escapeHtml(question.prompt || question.label || '') + '</legend>';
		html += '<div class="zenith-zoho-integration-finder__options">';
		options.forEach(function (opt, index) {
			var id = 'zenith-if-' + question.id + '-' + index;
			html += '<label class="zenith-zoho-integration-finder__option" for="' + id + '">';
			html += '<input class="zenith-zoho-integration-finder__option-input" type="' + inputType + '" id="' + id + '" name="zenith_if_' + escapeAttr(question.id) + '" value="' + escapeAttr(opt.value) + '" />';
			html += '<span>' + escapeHtml(opt.label) + '</span></label>';
		});
		html += '</div>';
		if (question.allow_other) {
			html += '<label class="zenith-zoho-integration-finder__label" for="zenith-if-other-' + escapeAttr(question.id) + '">' + escapeHtml(text('otherLabel', 'Describe it briefly')) + '</label>';
			html += '<textarea class="zenith-zoho-integration-finder__other" id="zenith-if-other-' + escapeAttr(question.id) + '" data-other maxlength="200" hidden></textarea>';
		}
		if (question.hint) {
			html += '<p class="zenith-zoho-integration-finder__question-hint">' + escapeHtml(question.hint) + '</p>';
		}
		html += '</fieldset>';
		questionsMount.innerHTML = html;

if (state.questionHasRendered) {
    animateStage(questionsMount);
}
state.questionHasRendered = true;

restoreAnswer(question);
		toggleOtherField(question);
		var legend = questionsMount.querySelector('legend');
		if (legend && legend.focus) {
			legend.setAttribute('tabindex', '-1');
			legend.focus();
		}
	}

	function optionsFor(question) {
		var options = (question.options || []).map(function (opt) {
			return { value: opt.value, label: opt.label };
		});
		if (!question.bind_parties) {
			return options;
		}
		var parties = partyLabels();
		if (!parties) {
			return options;
		}
		return options.map(function (opt) {
			if (opt.value === 'a_to_b') {
				opt.label = 'One-way: ' + parties[0] + ' → ' + parties[1];
			} else if (opt.value === 'b_to_a') {
				opt.label = 'One-way: ' + parties[1] + ' → ' + parties[0];
			} else if (opt.value === 'system_a') {
				opt.label = parties[0];
			} else if (opt.value === 'system_b') {
				opt.label = parties[1];
			}
			return opt;
		});
	}

	function partyLabels() {
		var ids = selectedSystemIds();
		if (ids.length >= 2) {
			return [labelForSystem(ids[0]), labelForSystem(ids[1])];
		}
		var detected = state.detected && state.detected.systems ? state.detected.systems : [];
		if (detected.length >= 2) {
			return [detected[0].label, detected[1].label];
		}
		return null;
	}

	function selectedSystemIds() {
		var selected = state.answers.systems;
		if (!Array.isArray(selected)) {
			return [];
		}
		return selected.filter(function (id) {
			return id && id !== 'not_sure' && id !== 'other';
		});
	}

	function labelForSystem(id) {
		var systemsQuestion = null;
		state.questions.forEach(function (question) {
			if (question.id === 'systems') {
				systemsQuestion = question;
			}
		});
		var label = id;
		if (systemsQuestion && systemsQuestion.options) {
			systemsQuestion.options.forEach(function (opt) {
				if (opt.value === id) {
					label = opt.label;
				}
			});
		}
		if (id === 'other' && state.otherText.systems) {
			return state.otherText.systems;
		}
		return label;
	}

	function hasPendingBranch() {
		return state.questions.some(function (question) {
			if (!question.show_if || isVisible(question)) {
				return false;
			}
			var current = state.answers[question.show_if.id];
			return current == null || current === '';
		});
	}

	function restoreAnswer(question) {
		var existing = state.answers[question.id];
		if (existing == null) {
			(question.preselected || []).forEach(function (value) {
				var el = questionsMount.querySelector('input[value="' + cssEscape(value) + '"]');
				if (el) {
					el.checked = true;
				}
			});
		} else if (Array.isArray(existing)) {
			existing.forEach(function (value) {
				var el = questionsMount.querySelector('input[value="' + cssEscape(value) + '"]');
				if (el) {
					el.checked = true;
				}
			});
		} else {
			var picked = questionsMount.querySelector('input[value="' + cssEscape(String(existing)) + '"]');
			if (picked) {
				picked.checked = true;
			}
		}
		var other = questionsMount.querySelector('[data-other]');
		var key = question.id === 'systems' ? 'systems' : 'data';
		if (other && state.otherText[key]) {
			other.value = state.otherText[key];
		}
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

	function rememberOther(question) {
		if (!question.allow_other) {
			return;
		}
		var field = questionsMount.querySelector('[data-other]');
		if (!field) {
			return;
		}
		var key = question.id === 'systems' ? 'systems' : 'data';
		state.otherText[key] = (field.value || '').trim();
	}

	function toggleOtherField(question) {
		if (!question || !question.allow_other || !questionsMount) {
			return;
		}
		var field = questionsMount.querySelector('[data-other]');
		var label = field ? field.previousElementSibling : null;
		var other = questionsMount.querySelector('input[value="other"]');
		var show = other && other.checked;
		if (field) {
			field.hidden = !show;
		}
		if (label && label.tagName === 'LABEL') {
			label.hidden = !show;
		}
	}

	function payloadAnswers() {
		var answers = {};
		Object.keys(state.answers).forEach(function (key) {
			if (state.answers[key] != null) {
				answers[key] = state.answers[key];
			}
		});
		if (state.otherText.systems) {
			answers.systems_other = state.otherText.systems;
		}
		if (state.otherText.data) {
			answers.data_other = state.otherText.data;
		}
		return answers;
	}

	function showResult(data) {
    state.result = data;
    updateJourney(3, true);
		var assessment = data.assessment || {};
		track('completed', {
			complexity: assessment.complexity || '',
			confidence: data.confidence || '',
			systems: (assessment.systems || []).length,
			opportunities: (assessment.opportunities || []).length
		});
		(assessment.opportunities || []).forEach(function (opportunity) {
			track('opportunity_detected', {
				id: opportunity.id || '',
				complexity: opportunity.complexity || '',
				confidence: opportunity.confidence || ''
			});
		});
		if (resultMount) {
			resultMount.innerHTML = renderAssessment(assessment);
		}
		if (window.ZenithConsultation) {
			window.ZenithConsultation.present(root, data.consultation);
		}
		showPanel('result');
		var heading = panels.result ? panels.result.querySelector('h2') : null;
		if (heading) {
			heading.setAttribute('tabindex', '-1');
			heading.focus();
		}
	}

	function renderAssessment(assessment) {
		var html = '';
		html += '<p class="zenith-zoho-integration-finder__summary">' + escapeHtml(assessment.summary || '') + '</p>';
		if (assessment.consultant_note) {
			html += '<p class="zenith-zoho-integration-finder__note">' + escapeHtml(assessment.consultant_note) + '</p>';
		}
		html += '<div class="zenith-zoho-integration-finder__facts">';
		html += fact(text('systems', 'Systems'), assessment.systems || [], false);
		html += fact(text('dataFlow', 'Data flow'), (assessment.data_flows || []).map(function (flow) {
			return flow.label;
		}), false);
		html += '<section class="zenith-zoho-integration-finder__fact">';
		html += '<h3 class="zenith-zoho-integration-finder__fact-label">' + escapeHtml(text('overall', 'Overall complexity')) + '</h3>';
		if (assessment.complexity_label) {
			html += '<p class="zenith-zoho-integration-finder__complexity">' + escapeHtml(assessment.complexity_label) + '</p>';
			html += '<p class="zenith-zoho-integration-finder__explain">' + escapeHtml(assessment.complexity_explanation || '') + '</p>';
		} else {
			html += '<p class="zenith-zoho-integration-finder__explain">Not enough detail to estimate complexity yet.</p>';
		}
		html += '</section></div>';

		if (assessment.opportunities && assessment.opportunities.length) {
			html += '<div class="zenith-zoho-integration-finder__cards">';
			assessment.opportunities.forEach(function (opportunity) {
				html += '<article class="zenith-zoho-integration-finder__card">';
				html += '<h3 class="zenith-zoho-integration-finder__card-title">' + escapeHtml(opportunity.title || '') + '</h3>';
				html += '<p>' + escapeHtml(opportunity.summary || '') + '</p>';
				html += '<p><span class="zenith-zoho-integration-finder__kicker">' + escapeHtml(text('approach', 'Potential approach')) + '</span>' + escapeHtml(opportunity.approach || '') + '</p>';
				if (opportunity.complexity_label) {
					html += '<p><span class="zenith-zoho-integration-finder__kicker">' + escapeHtml(text('complexity', 'Complexity')) + '</span>' + escapeHtml(opportunity.complexity_label) + '</p>';
				}
				if (opportunity.why_it_matters) {
					html += '<p><span class="zenith-zoho-integration-finder__kicker">' + escapeHtml(text('why', 'Why it may matter')) + '</span>' + escapeHtml(opportunity.why_it_matters) + '</p>';
				}
				html += '</article>';
			});
			html += '</div>';
		}

		if (assessment.discovery_questions && assessment.discovery_questions.length) {
			html += '<section class="zenith-zoho-integration-finder__discovery">';
			html += '<h3 class="zenith-zoho-integration-finder__section-title">' + escapeHtml(text('discovery', 'Things to confirm during technical discovery')) + '</h3>';
			html += '<ul class="zenith-zoho-integration-finder__discovery-list">';
			assessment.discovery_questions.forEach(function (item) {
				html += '<li>' + escapeHtml(item) + '</li>';
			});
			html += '</ul></section>';
		}

		if (assessment.workload && assessment.workload.summary) {
			html += '<section class="zenith-zoho-integration-finder__workload">';
			html += '<h3 class="zenith-zoho-integration-finder__fact-label">' + escapeHtml(assessment.workload.label || 'Indicative manual workload') + '</h3>';
			html += '<p class="zenith-zoho-integration-finder__complexity">' + escapeHtml(assessment.workload.summary) + '</p>';
			html += '<p class="zenith-zoho-integration-finder__explain">' + escapeHtml(assessment.workload.note || '') + '</p>';
			html += '</section>';
		}
		return html;
	}

	function fact(label, items) {
		var html = '<section class="zenith-zoho-integration-finder__fact">';
		html += '<h3 class="zenith-zoho-integration-finder__fact-label">' + escapeHtml(label) + '</h3>';
		if (!items.length) {
			html += '<p class="zenith-zoho-integration-finder__explain">—</p>';
		} else {
			html += '<ul class="zenith-zoho-integration-finder__fact-list">';
			items.forEach(function (item) {
				html += '<li>' + escapeHtml(item) + '</li>';
			});
			html += '</ul>';
		}
		html += '</section>';
		return html;
	}

	function updateAssessmentProgress() {
    if (!assessmentProgress || !assessmentStepLabel || !assessmentProgressBar) {
        return;
    }

    var questions = visibleQuestions();
    var total = questions.length;

    if (!total) {
        assessmentProgress.setAttribute('aria-valuenow', '0');
        assessmentStepLabel.textContent = '';
        assessmentProgressBar.style.width = '0%';
        return;
    }

    var current = state.index + 1;
    var percentage = Math.round((current / total) * 100);

    assessmentProgress.setAttribute(
        'aria-valuenow',
        String(percentage)
    );

    assessmentStepLabel.textContent = text(
        'stepOf',
        'Question %1$s of %2$s'
    )
        .replace('%1$s', String(current))
        .replace('%2$s', String(total));

    assessmentProgressBar.style.width = percentage + '%';
}

	function journeyStepForQuestion(question) {
    var stages = {
        systems: 0,
        data_types: 0,

        direction: 1,
        source_of_truth: 1,
        trigger: 1,

        volume: 2,
        existing_integration: 2,
        requirements: 2
    };

    if (!question || !question.id) {
        return 0;
    }

    return Object.prototype.hasOwnProperty.call(stages, question.id)
        ? stages[question.id]
        : 0;
}

function updateJourney(activeStep, allComplete, currentQuestion) {
    var questions = visibleQuestions();
    var steps = root.querySelectorAll('[data-journey-step]');

    steps.forEach(function (item) {
        var index = parseInt(item.getAttribute('data-journey-step'), 10);

        if (isNaN(index)) {
            return;
        }

        var stageQuestions = questions.filter(function (question) {
            return journeyStepForQuestion(question) === index;
        });

        var complete = Boolean(allComplete) || index < activeStep;
        var active = !allComplete && index === activeStep;

        var number = item.querySelector('[data-journey-number]');
        var progressTrack = item.querySelector('[data-journey-progress]');
        var progressFill = item.querySelector('[data-journey-progress-fill]');

        var percentage = 0;

        if (complete) {
            percentage = 100;
        } else if (active && currentQuestion && stageQuestions.length) {
            var cardIndex = stageQuestions.findIndex(function (question) {
                return question.id === currentQuestion.id;
            });

            if (cardIndex !== -1) {
                percentage = ((cardIndex + 1) / stageQuestions.length) * 100;
            }
        }

        if (progressTrack) {
            progressTrack.hidden = stageQuestions.length < 2;
        }

        if (progressFill) {
            progressFill.style.width = percentage + '%';
        }

        item.classList.toggle('is-active', active);
        item.classList.toggle('is-complete', complete);

        if (number) {
            number.textContent = complete ? '✓' : String(index + 1);
        }

        if (active) {
            item.setAttribute('aria-current', 'step');
        } else {
            item.removeAttribute('aria-current');
        }
    });
}

function animateStage(element) {
    if (!element) {
        return;
    }

    element.classList.remove(
        'zenith-tool-slide-in',
        'zenith-if-fade-in'
    );

    void element.offsetWidth;

    element.classList.add('zenith-if-fade-in');
}

	function showPanel(name) {
		state.name = name;
		root.setAttribute('data-state', name);
		Object.keys(panels).forEach(function (key) {
			if (!panels[key]) {
				return;
			}
			panels[key].hidden = key !== name;
		});
		animateStage(panels[name]);
	}

	function startLoading() {
		stopLoading();
		var messages = cfg.loadingMessages || [];
		var index = 0;
		if (loadingDetail) {
			loadingDetail.textContent = messages[0] || '';
		}
		if (!messages.length) {
			return;
		}
		loadingTimer = window.setInterval(function () {
			index = (index + 1) % messages.length;
			if (loadingDetail) {
				loadingDetail.textContent = messages[index];
			}
		}, 1600);
	}

	function stopLoading() {
		if (loadingTimer) {
			window.clearInterval(loadingTimer);
			loadingTimer = null;
		}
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
				if (!response.ok || !body || body.success === false) {
					throw new Error('request failed');
				}
				return body;
			});
		});
	}

	function answerMeta(question, answer) {
		if (Array.isArray(answer)) {
			return {
				question: question.id,
				count: answer.length
			};
		}
		return {
			question: question.id,
			value: typeof answer === 'string' ? answer : ''
		};
	}

	function resultMeta() {
		var assessment = state.result && state.result.assessment ? state.result.assessment : {};
		return {
			complexity: assessment.complexity || '',
			confidence: state.result && state.result.confidence ? state.result.confidence : ''
		};
	}

	function track(suffix, payload) {
		var events = cfg.analyticsEvents || {};
		var prefix = cfg.analyticsPrefix || 'zoho_integration_finder';
		var eventName = events[suffix] || (prefix + '_' + suffix);
		var data = payload || {};
		try {
			if (typeof window.gtag === 'function') {
				window.gtag('event', eventName, data);
			} else if (window.dataLayer && Array.isArray(window.dataLayer)) {
				window.dataLayer.push(Object.assign({ event: eventName }, data));
			}
		} catch (e) {
			// Analytics must not break the assessment.
		}
	}

	function text(key, fallback) {
		return (cfg.i18n && cfg.i18n[key]) || fallback;
	}

	function showError(name, message) {
		var el = root.querySelector('[data-error-for="' + name + '"]');
		if (!el) {
			return;
		}
		el.hidden = false;
		el.textContent = message;
	}

	function clearError(name) {
		var el = root.querySelector('[data-error-for="' + name + '"]');
		if (!el) {
			return;
		}
		el.hidden = true;
		el.textContent = '';
	}

	function escapeHtml(str) {
		return String(str == null ? '' : str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#39;');
	}

	function escapeAttr(str) {
		return escapeHtml(str);
	}

	function cssEscape(value) {
		if (window.CSS && CSS.escape) {
			return CSS.escape(value);
		}
		return String(value).replace(/["\\]/g, '\\$&');
	}
})();
