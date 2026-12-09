/**
 * Shared booking correlation for Zenith interactive tools.
 * The consultation reference is created by the server. Browser storage only
 * remembers it so a later tool on the same visit can be attached.
 */
(function () {
	'use strict';

	var cfg = window.zenithConsultation || {};
	var STORAGE = 'zenith_consultation_reference';

	function valid(reference) {
		return /^ZN-[ABCDEFGHJKLMNPQRSTUVWXYZ23456789]{8}$/.test(reference || '');
	}

	function currentReference() {
		try {
			var value = window.sessionStorage.getItem(STORAGE) || '';
			return valid(value) ? value : '';
		} catch (error) {
			return '';
		}
	}

	function remember(reference) {
		if (!valid(reference)) {
			return;
		}
		try {
			window.sessionStorage.setItem(STORAGE, reference);
		} catch (error) {
			return;
		}
	}

	function track(name, tool) {
		var payload = { tool: tool || '' };
		try {
			if (window.dataLayer && typeof window.dataLayer.push === 'function') {
				window.dataLayer.push({ event: name, tool: payload.tool });
			}
			if (typeof window.gtag === 'function') {
				window.gtag('event', name, payload);
			}
		} catch (error) {
			return;
		}
	}

	function withReference(payload) {
		var reference = currentReference();
		if (reference && payload && typeof payload === 'object') {
			payload.consultation_reference = reference;
		}
		return payload;
	}

	function present(root, consultation) {
		if (!root || !consultation || !valid(consultation.reference)) {
			return;
		}
		remember(consultation.reference);
		root.setAttribute('data-consultation-reference', consultation.reference);

		var mount = root.querySelector('[data-consultation-mount]');
		if (!mount) {
			mount = document.createElement('div');
			mount.className = 'zenith-consultation';
			mount.setAttribute('data-consultation-mount', '');
			var book = root.querySelector('[data-action="book"]');
			if (book && book.parentNode) {
				book.parentNode.insertBefore(mount, book);
			} else {
				root.appendChild(mount);
			}
		}
		while (mount.firstChild) {
			mount.removeChild(mount.firstChild);
		}

		var ready = document.createElement('p');
		ready.className = 'zenith-consultation__ready';
		ready.textContent = 'Your assessment is ready.';

		var label = document.createElement('p');
		label.className = 'zenith-consultation__label';
		label.appendChild(document.createTextNode('Consultation Reference'));

		var code = document.createElement('span');
		code.className = 'zenith-consultation__reference';
		code.textContent = consultation.reference;
		label.appendChild(document.createTextNode(' '));
		label.appendChild(code);

		var note = document.createElement('p');
		note.className = 'zenith-consultation__note';
		note.textContent = "We'll use your consultation information to prepare for the discussion.";

		var status = document.createElement('p');
		status.className = 'zenith-consultation__status';
		status.setAttribute('role', 'status');
		status.setAttribute('aria-live', 'polite');
		status.setAttribute('data-consultation-status', '');

		mount.appendChild(ready);
		mount.appendChild(label);
		mount.appendChild(note);
		mount.appendChild(status);
		track('zenith_consultation_completed', consultation.tool || '');
	}

	function openBooking(event, anchor, root) {
		var reference = '';
		if (root) {
			reference = root.getAttribute('data-consultation-reference') || '';
		}
		if (!valid(reference)) {
			reference = currentReference();
		}
		if (!valid(reference) || !anchor) {
			return false;
		}
		event.preventDefault();
		track('zenith_consultation_booking_clicked', '');
		var status = root ? root.querySelector('[data-consultation-status]') : null;
		if (status) {
			status.textContent = 'Opening booking.';
		}
		var endpoint = String(cfg.restUrl || '/wp-json/zenith/v1/').replace(/\/?$/, '/');
		fetch(endpoint + 'consultation/' + encodeURIComponent(reference) + '/prepare-booking', {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': cfg.restNonce || ''
			}
		}).then(function (response) {
			return response.json().then(function (body) {
				if (!response.ok || !body || !body.booking_url) {
					throw new Error('booking');
				}
				return body.booking_url;
			});
		}).then(function (url) {
			window.open(url, '_blank', 'noopener');
		}).catch(function () {
			if (status) {
				status.textContent = 'Opening the booking page.';
			}
			window.open(anchor.href, '_blank', 'noopener');
		});
		return true;
	}

	window.ZenithConsultation = {
		currentReference: currentReference,
		withReference: withReference,
		present: present,
		openBooking: openBooking
	};
}());
