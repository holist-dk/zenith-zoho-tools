/**
 * Zenith Zoho Agent MCP Setup Planner.
 * State: intro → analyzing → questions → building → result | error.
 * The description is sent as data. This script does not call MCP servers.
 */
(function () {
	'use strict';

	var cfg = window.zenithZohoAgentMcpPlanner || {};
	var root = document.getElementById('zenith-zoho-agent-mcp-planner');
	if (!root) {
		return;
	}

	var state = {
		name: 'intro',
		description: '',
		answers: {},
		otherText: '',
		questions: [],
		index: 0,
		questionHasRendered: false,
		result: null,
		notice: '',
		lastPhase: 'analyze'
	};

	var panels = {
		intro: root.querySelector('[data-panel="intro"]'),
		analyzing: root.querySelector('[data-panel="analyzing"]'),
		questions: root.querySelector('[data-panel="questions"]'),
		result: root.querySelector('[data-panel="result"]'),
		error: root.querySelector('[data-panel="error"]')
	};

	var form = root.querySelector('.zenith-zoho-agent-mcp-planner__form');
	var descriptionInput = root.querySelector('#zenith-zoho-agent-mcp-description');
	var questionsMount = root.querySelector('[data-questions]');
	var assessmentProgress = root.querySelector('[data-progress]');
	var assessmentStepLabel = root.querySelector('[data-step-label]');
	var assessmentProgressBar = root.querySelector('[data-progress-bar]');
	var continueBtn = root.querySelector('[data-action="continue"]');
	var loadingDetail = root.querySelector('[data-loading-detail]');
	var noticeEl = root.querySelector('[data-notice]');
	var resultMount = root.querySelector('[data-result]');
	var loadingTimer = null;

	function updateAssessmentProgress(visible) {
    if (!assessmentProgress || !assessmentStepLabel || !assessmentProgressBar) {
        return;
    }

    visible = visible || visibleQuestions();

    var total = visible.length;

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
        'progress',
        'Question %1$s of %2$s'
    )
        .replace('%1$s', String(current))
        .replace('%2$s', String(total));

    assessmentProgressBar.style.width = percentage + '%';
}

	function journeyStepForQuestion(question) {
    var stages = {
        systems: 0,
        access: 1,
        sensitive_actions: 1,
        confirmation: 1,
        environment: 2,
        users: 2,
        authentication: 2,
        secrets: 2,
        scope: 2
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
            progressTrack.hidden = stageQuestions.length < 2 ||
                (!complete && (!active || !currentQuestion));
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
		if (!event.target.classList.contains('zenith-zoho-agent-mcp-planner__option-input')) {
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
			showError('description', text('descriptionError', 'Describe what you want the Zoho Agent to do. A sentence or two is enough.'));
			descriptionInput.focus();
			return;
		}
		state.description = value;
		state.answers = {};
		state.otherText = '';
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
			request('plan');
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
		request('plan');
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

    if (phase === 'plan') {
        updateJourney(3);
    }

    showPanel(phase === 'plan' ? 'building' : 'analyzing');
		startLoading();
		post({
			description: state.description,
			answers: payloadAnswers(),
			phase: phase
		}).then(function (data) {
			stopLoading();
			if (data.notice) {
				state.notice = data.notice;
			}
			if (data.phase === 'questions' && data.questions && data.questions.length && phase !== 'plan') {
				state.questions = data.questions;
				state.index = 0;
				state.questionHasRendered = false;
				showPanel('questions');
				renderQuestion();
				return;
			}
			if (data.plan) {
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
		state.otherText = '';
		state.questions = [];
		state.index = 0;
		state.result = null;
		state.questionHasRendered = false;
		state.notice = '';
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
		return state.questions.filter(function (question) {
			return isVisible(question, {});
		});
	}

	function isVisible(question, stack) {
		if (!question || !question.show_if) {
			return true;
		}
		if (stack[question.id]) {
			return false;
		}
		stack[question.id] = true;
		var parent = questionById(question.show_if.id);
		if (parent && !isVisible(parent, stack)) {
			return false;
		}
		var current = state.answers[question.show_if.id];
		if (current == null || current === '' || (Array.isArray(current) && !current.length)) {
			return !!question.show_by_default;
		}
		var values = Array.isArray(current) ? current : [current];
		var any = question.show_if.any || [];
		for (var i = 0; i < values.length; i++) {
			if (any.indexOf(values[i]) !== -1) {
				return true;
			}
		}
		return false;
	}

	function questionById(id) {
		for (var i = 0; i < state.questions.length; i++) {
			if (state.questions[i].id === id) {
				return state.questions[i];
			}
		}
		return null;
	}

	function currentQuestion() {
		var visible = visibleQuestions();
		return visible[state.index] || null;
	}

	function renderQuestion() {
		var question = currentQuestion();
		if (!question || !questionsMount) {
			request('plan');
			return;
		}
		updateJourney(journeyStepForQuestion(question), false, question);
		var visible = visibleQuestions();
		updateAssessmentProgress(visible);
		if (continueBtn) {
			var last = state.index >= visible.length - 1;
			continueBtn.textContent = last ? text('create', 'Create My MCP Setup Plan') : text('continue', 'Continue');
		}
		if (noticeEl) {
			noticeEl.hidden = !state.notice;
			noticeEl.textContent = state.notice || '';
		}

		var inputType = question.type === 'multi' ? 'checkbox' : 'radio';
		var html = '<fieldset class="zenith-zoho-agent-mcp-planner__fieldset">';
		html += '<legend class="zenith-zoho-agent-mcp-planner__question-label">' + escapeHtml(question.prompt || '') + '</legend>';
		html += '<div class="zenith-zoho-agent-mcp-planner__options" role="group">';
		(question.options || []).forEach(function (opt, index) {
			var id = 'zenith-mcp-' + question.id + '-' + index;
			html += '<label class="zenith-zoho-agent-mcp-planner__option" for="' + id + '">';
			html += '<input class="zenith-zoho-agent-mcp-planner__option-input" type="' + inputType + '" id="' + id + '" name="zenith_mcp_' + escapeAttr(question.id) + '" value="' + escapeAttr(opt.value) + '" />';
			html += '<span>' + escapeHtml(opt.label) + '</span></label>';
		});
		html += '</div>';
		if (question.id === 'systems') {
			html += '<label class="zenith-zoho-agent-mcp-planner__label" for="zenith-mcp-other-systems" hidden>' + escapeHtml(text('otherLabel', 'Which system?')) + '</label>';
			html += '<textarea class="zenith-zoho-agent-mcp-planner__other" id="zenith-mcp-other-systems" data-other maxlength="160" hidden></textarea>';
		}
		if (question.hint) {
			html += '<p class="zenith-zoho-agent-mcp-planner__question-hint">' + escapeHtml(question.hint) + '</p>';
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
		if (other && state.otherText) {
			other.value = state.otherText;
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
		if (!question || question.id !== 'systems') {
			return;
		}
		var field = questionsMount.querySelector('[data-other]');
		if (!field) {
			return;
		}
		state.otherText = (field.value || '').trim();
	}

	function toggleOtherField(question) {
		if (!question || question.id !== 'systems' || !questionsMount) {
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
		state.questions.forEach(function (question) {
			if (!isVisible(question, {})) {
				return;
			}
			var value = state.answers[question.id];
			if (value != null && value !== '' && !(Array.isArray(value) && !value.length)) {
				answers[question.id] = value;
			}
		});
		if (state.otherText && answers.systems && answers.systems.indexOf('other') !== -1) {
			answers.systems_other = state.otherText;
		}
		return answers;
	}

	function showResult(data) {
		state.result = data;
		updateJourney(3, true);
		var plan = data.plan || {};
		track('completed', {
			review_level: plan.review_level || '',
			systems: (plan.systems || []).length,
			tools: (plan.tools || []).length
		});
		if (isHighReview(plan.review_level)) {
			track('high_risk_detected', { review_level: plan.review_level || '' });
		}
		if (resultMount) {
			resultMount.innerHTML = renderPlan(plan);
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

	function isHighReview(level) {
		return level === 'Significant Security Review' || level === 'High Security Review';
	}

	function renderPlan(plan) {
	var objective = plan.objective || {};
	var systems = plan.systems || [];
	var capabilities = objective.primary_capabilities || [];
	var tools = (plan.tools || []).map(function (tool) {
		return tool.tool_name || '';
	}).filter(Boolean);

	var permissions = plan.permissions && plan.permissions.by_system
		? summarizePermissions(plan.permissions.by_system)
		: [];

	var html = '<div class="zenith-zoho-agent-mcp-planner__overview">';
	html += '<h3 class="zenith-zoho-agent-mcp-planner__section-title">Your setup at a glance</h3>';

	if (objective.summary) {
		html += '<p class="zenith-zoho-agent-mcp-planner__copy">' + escapeHtml(objective.summary) + '</p>';
	}

	html += '<div class="zenith-zoho-agent-mcp-planner__overview-grid">';
	html += renderSummaryCard('Zoho systems', systems);
	html += renderSummaryCard('Agent capabilities', capabilities);
	html += renderSummaryCard('Suggested MCP tools', tools);
	html += renderSummaryCard('Access by system', permissions);

	if (plan.review_level) {
		html += renderSummaryCard('Security review level', [plan.review_level]);
	}

	html += '</div>';
	html += '</div>';

	// Keep the complete technical report available, but collapsed by default.
	html += '<details class="zenith-zoho-agent-mcp-planner__full-plan">';
	html += '<summary>View full technical plan</summary>';
	html += '<div class="zenith-zoho-agent-mcp-planner__full-plan-content">';

	(plan.sections || []).forEach(function (section) {
		html += '<section class="zenith-zoho-agent-mcp-planner__section">';
		html += '<h3 class="zenith-zoho-agent-mcp-planner__section-title">' + escapeHtml(section.number + '. ' + section.title) + '</h3>';

		(section.blocks || []).forEach(function (block) {
			html += renderBlock(block);
		});

		html += '</section>';
	});

	html += '</div>';
	html += '</details>';

	return html;
}

function renderSummaryCard(title, items) {
	if (!items || !items.length) {
		return '';
	}

	var html = '<article class="zenith-zoho-agent-mcp-planner__overview-card">';
	html += '<h4>' + escapeHtml(title) + '</h4>';
	html += '<ul>';

	items.forEach(function (item) {
		html += '<li>' + escapeHtml(item) + '</li>';
	});

	html += '</ul>';
	html += '</article>';

	return html;
}

function summarizePermissions(rows) {
	var actions = ['read', 'create', 'update', 'delete', 'send', 'execute', 'approve'];
	var summaries = [];

	rows.forEach(function (row) {
		var details = [];

		actions.forEach(function (action) {
			if (row[action] && row[action].length) {
				var label = action.charAt(0).toUpperCase() + action.slice(1);
				details.push(label + ': ' + row[action].join(', '));
			}
		});

		if (details.length) {
			summaries.push((row.system || 'System') + ' — ' + details.join('; '));
		}
	});

	return summaries;
}

	function renderBlock(block) {
		if (!block) {
			return '';
		}
		if (block.type === 'p') {
			return '<p class="zenith-zoho-agent-mcp-planner__copy">' + escapeHtml(block.text || '') + '</p>';
		}
		if (block.type === 'list' || block.type === 'steps') {
			var items = block.items || [];
			if (!items.length) {
				return '';
			}
			var tag = block.type === 'steps' ? 'ol' : 'ul';
			var html = '';
			if (block.label) {
				html += '<h4 class="zenith-zoho-agent-mcp-planner__kicker">' + escapeHtml(block.label) + '</h4>';
			}
			html += '<' + tag + ' class="zenith-zoho-agent-mcp-planner__' + (block.type === 'steps' ? 'steps' : 'list') + '">';
			items.forEach(function (item) {
				html += '<li>' + escapeHtml(item) + '</li>';
			});
			html += '</' + tag + '>';
			return html;
		}
		if (block.type === 'checklist') {
			var list = '<ul class="zenith-zoho-agent-mcp-planner__checklist">';
			(block.items || []).forEach(function (item) {
				list += '<li>' + escapeHtml(item) + '</li>';
			});
			list += '</ul>';
			return list;
		}
		if (block.type === 'diagram') {
			return '<pre class="zenith-zoho-agent-mcp-planner__diagram">' + escapeHtml(block.text || '') + '</pre>';
		}
		if (block.type === 'tools') {
			return renderTools(block.items || []);
		}
		if (block.type === 'permissions') {
			return renderPermissions(block.items || []);
		}
		if (block.type === 'controls') {
			return renderControls(block.items || []);
		}
		return '';
	}

	function renderTools(tools) {
		if (!tools.length) {
			return '<p class="zenith-zoho-agent-mcp-planner__copy">' + escapeHtml(text('emptyTools', 'No MCP tools are recommended until the task is clearer.')) + '</p>';
		}
		var html = '<div class="zenith-zoho-agent-mcp-planner__inventory">';
		tools.forEach(function (tool) {
			html += '<article class="zenith-zoho-agent-mcp-planner__tool">';
			html += '<h4 class="zenith-zoho-agent-mcp-planner__tool-name">' + escapeHtml(tool.tool_name || '') + '</h4>';
			html += '<p class="zenith-zoho-agent-mcp-planner__kind">' + escapeHtml(tool.kind || 'Suggested MCP tool') + '</p>';
			html += '<dl class="zenith-zoho-agent-mcp-planner__meta">';
			html += meta('System', tool.system);
			html += meta('Operation', tool.operation);
			html += meta('Access', tool.recommended_access);
			html += meta('Risk', tool.risk_level, true);
			html += meta('Confirmation', tool.confirmation_required);
			html += '</dl>';
			html += '<p class="zenith-zoho-agent-mcp-planner__purpose">' + escapeHtml(tool.purpose || '') + '</p>';
			html += '</article>';
		});
		html += '</div>';
		return html;
	}

	function meta(label, value, isRisk) {
    var shown = value || text('none', 'None');
    var body = isRisk ? riskLabel(value) : escapeHtml(shown);
    return '<div><dt>' + escapeHtml(label) + '</dt><dd>' + body + '</dd></div>';
}

	function riskLabel(level) {
		var name = level || 'Low';
		var slug = String(name).toLowerCase();
		return '<span class="zenith-zoho-agent-mcp-planner__risk zenith-zoho-agent-mcp-planner__risk--' + escapeAttr(slug) + '">' + escapeHtml(name) + '</span>';
	}

	function renderPermissions(rows) {
		if (!rows.length) {
			return '<p class="zenith-zoho-agent-mcp-planner__copy">' + escapeHtml(text('none', 'None')) + '</p>';
		}
		var html = '';
		rows.forEach(function (row) {
			html += '<article class="zenith-zoho-agent-mcp-planner__system">';
			html += '<h4>' + escapeHtml(row.system || '') + '</h4>';
			html += line('Read', row.read);
			html += line('Create', row.create);
			html += line('Update', row.update);
			html += line('Delete', row.delete);
			if (row.send && row.send.length) {
				html += line('Send', row.send);
			}
			if (row.execute && row.execute.length) {
				html += line('Execute', row.execute);
			}
			if (row.approve && row.approve.length) {
				html += line('Approve', row.approve);
			}
			html += '</article>';
		});
		return html;
	}

	function line(label, items) {
		var value = (items && items.length) ? items.join(', ') : text('none', 'None');
		return '<p><strong>' + escapeHtml(label) + ':</strong> ' + escapeHtml(value) + '</p>';
	}

	function renderControls(items) {
		var html = '';
		items.forEach(function (item) {
			html += '<article class="zenith-zoho-agent-mcp-planner__control">';
			html += '<h4>' + escapeHtml(item.title || '') + '</h4>';
			html += '<p>' + escapeHtml(item.detail || '') + '</p>';
			html += '</article>';
		});
		return html;
	}

	function animateStage(element) {
    if (!element) {
        return;
    }

    element.classList.remove(
        'zenith-tool-slide-in',
        'zenith-mcp-fade-in'
    );

    void element.offsetWidth;

    element.classList.add('zenith-mcp-fade-in');
}

	function showPanel(name) {
		state.name = name;
		root.setAttribute('data-state', name);
		var visible = name === 'building' ? 'analyzing' : name;
		Object.keys(panels).forEach(function (key) {
			if (!panels[key]) {
				return;
			}
			panels[key].hidden = key !== visible;
		});
		if (visible === 'analyzing') {
			var title = root.querySelector('[data-loading-title]');
			if (title) {
				title.textContent = text('loading', 'Building your MCP setup plan...');
			}
		}
		animateStage(panels[visible]);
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
		var plan = state.result && state.result.plan ? state.result.plan : {};
		return {
			review_level: plan.review_level || ''
		};
	}

	function track(suffix, payload) {
		var events = cfg.analyticsEvents || {};
		var prefix = cfg.analyticsPrefix || 'zoho_agent_mcp_planner';
		var eventName = events[suffix] || (prefix + '_' + suffix);
		var data = payload || {};
		try {
			if (typeof window.gtag === 'function') {
				window.gtag('event', eventName, data);
			} else if (window.dataLayer && Array.isArray(window.dataLayer)) {
				window.dataLayer.push(Object.assign({ event: eventName }, data));
			}
		} catch (e) {
			// Analytics must not break the planner.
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
