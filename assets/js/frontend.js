(function () {
    'use strict';

    if (typeof seBookingBooking === 'undefined') {
        return;
    }

    /*
     * Wizard extensions. An add-on script (enqueued after this one) pushes a
     * function onto window.seBookingWizardExtensions; it is called once per
     * booking form with the wizard API (see wizardApi() below), after the core
     * steps are rendered. Extensions pushed after the forms started run at once.
     * Steps an add-on adds before Service print their step label and panel through
     * the se_booking_pro_frontend_booking_form_step_labels and
     * se_booking_pro_frontend_booking_form_before_service actions, numbered below 2
     * (data-step / data-panel); the wizard starts at the lowest panel number.
     * Steps between Customer (6) and Confirm (8), e.g. 7, print theirs through
     * se_booking_pro_frontend_booking_form_step_labels_before_confirm and
     * se_booking_pro_frontend_booking_form_before_confirm and register with
     * api.addStep().
     */
    var extensions = window.seBookingWizardExtensions = window.seBookingWizardExtensions || [];
    var wizardApis = [];

    function runExtension(extension, api) {
        if (typeof extension !== 'function') {
            return;
        }
        try {
            extension(api);
        } catch (error) {
            if (window.console && window.console.error) {
                window.console.error(error);
            }
        }
    }

    function start() {
        var apps = document.querySelectorAll('.se-booking-app');
        if (!apps.length) {
            return;
        }

        Array.prototype.forEach.call(apps, function (app) {
            wizardApis.push(initApp(app));
        });

        extensions.push = function () {
            Array.prototype.slice.call(arguments).forEach(function (extension) {
                Array.prototype.push.call(extensions, extension);
                wizardApis.forEach(function (api) {
                    runExtension(extension, api);
                });
            });
            return extensions.length;
        };
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }

    function initApp(app) {
        var services = Array.isArray(seBookingBooking.services) ? seBookingBooking.services.slice() : [];
        var locations = Array.isArray(seBookingBooking.locations) ? seBookingBooking.locations.slice() : [];
        var restUrl = String(seBookingBooking.restUrl || '').replace(/\/$/, '');
        var paymentMethods = Array.isArray(seBookingBooking.paymentMethods) ? seBookingBooking.paymentMethods.slice() : [];
        var defaultPaymentMethod = String(seBookingBooking.defaultPaymentMethod || '');
        var state = {
            step: 0,
            locationId: 0,
            location: null,
            serviceId: 0,
            staffId: 0,
            date: '',
            flexibleDate: false,
            flexibleAvailability: [],
            slot: null,
            staff: [],
            customer: {
                name: '',
                email: '',
                phone: '',
                notes: '',
            },
            quote: null,
            booking: null,
            paymentMethod: 'manual',
            paymentRendered: false,
        };
        var slotLoadSequence = 0;
        var serviceFilters = [];
        var noServicesMessage = '';
        var firstStep = 2;
        var extraSteps = [];
        var requestFilters = [];
        var validators = [];
        var serviceMetaRenderers = [];
        var confirmationRowRenderers = [];
        var serviceChangeListeners = [];

        function $(selector) {
            return app.querySelector(selector);
        }

        function $all(selector) {
            return Array.prototype.slice.call(app.querySelectorAll(selector));
        }

        function t(key, fallback) {
            if (seBookingBooking.strings && seBookingBooking.strings[key]) {
                return String(seBookingBooking.strings[key]);
            }
            return fallback || '';
        }

        function availablePaymentMethods() {
            return paymentMethods.map(function (method) { return String((method && method.id) || '').toLowerCase(); }).filter(Boolean);
        }

        function financialTotal(financial, currency) {
            return financial && financial.amounts && typeof financial.amounts.grand_total !== 'undefined' ? money(financial.amounts.grand_total, financial.currency || currency) : '-';
        }

        // Notes for quote lines, keyed by line key: add-ons set
        // seBookingBooking.extensions.quote_line_notes = { line_key: 'Text' }.
        function financialLineNotes(financial) {
            var known = (seBookingBooking.extensions && seBookingBooking.extensions.quote_line_notes) || {};
            var notes = [];
            if (financial && Array.isArray(financial.lines)) {
                financial.lines.forEach(function (line) {
                    var note = known[String((line && line.key) || '')];
                    if (note && notes.indexOf(String(note)) === -1) {
                        notes.push(String(note));
                    }
                });
            }
            return notes;
        }

        function selectedTimezoneLabel() {
            var location = selectedLocation();
            var service = selectedService();
            return String((location && (location.timezone_label || location.timezone)) || (service && (service.timezone_label || service.timezone)) || 'Local time');
        }

        function formatUtcInTimezone(value, timezone) {
            if (!value) {
                return '-';
            }
            var parsed = new Date(String(value).replace(' ', 'T') + 'Z');
            if (isNaN(parsed.getTime())) {
                return String(value);
            }
            try {
                return new Intl.DateTimeFormat(undefined, {
                    dateStyle: 'medium',
                    timeStyle: 'short',
                    timeZone: String(timezone || 'UTC'),
                }).format(parsed);
            } catch (error) {
                return String(value);
            }
        }

        function isZeroTotal(financial) {
            return !!(financial && financial.amounts && '0.00' === String(financial.amounts.grand_total));
        }

        function normalizePaymentMethod(method) {
            if (isZeroTotal(state.quote)) {
                return 'no_payment_required';
            }
            var value = String(method || '').toLowerCase();
            var methods = availablePaymentMethods();
            if (methods.indexOf(value) >= 0) {
                return value;
            }
            return methods[0] || 'manual';
        }

        function isConfirmedBooking() {
            var status = state.booking ? String(state.booking.lifecycle_status || state.booking.status || '') : '';
            return 'confirmed' === status || 'checked_in' === status || 'in_progress' === status || 'completed' === status;
        }

        function escapeHtml(value) {
            return String(value || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function payloadData(payload) {
            if (payload && typeof payload === 'object' && payload.success !== undefined && payload.data && typeof payload.data === 'object') {
                return payload.data;
            }
            return payload || {};
        }

        function payloadArray(payload, key) {
            var data = payloadData(payload);
            if (Array.isArray(data[key])) {
                return data[key];
            }
            if (Array.isArray(payload && payload[key])) {
                return payload[key];
            }
            return [];
        }

        function payloadBooking(payload) {
            var data = payloadData(payload);
            if (data && data.booking && typeof data.booking === 'object') {
                return data.booking;
            }
            return payload || {};
        }

        function request(method, path, data) {
            // With plain permalinks restUrl already carries "?rest_route=", so a
            // query string on the path must be joined with "&" instead of "?".
            var url = restUrl + (restUrl.indexOf('?') >= 0 ? String(path).replace('?', '&') : path);
            var headers = {
                'Content-Type': 'application/json',
            };
            if (seBookingBooking.nonce) {
                headers['X-WP-Nonce'] = seBookingBooking.nonce;
            }

            var options = {
                method: String(method || 'GET').toUpperCase(),
                credentials: 'same-origin',
                headers: headers,
            };

            if ('GET' === options.method && data && typeof data === 'object') {
                var query = [];
                Object.keys(data).forEach(function (key) {
                    var value = data[key];
                    if (value === undefined || value === null || value === '') {
                        return;
                    }
                    query.push(encodeURIComponent(key) + '=' + encodeURIComponent(String(value)));
                });
                if (query.length) {
                    url += (url.indexOf('?') >= 0 ? '&' : '?') + query.join('&');
                }
            } else if (data) {
                options.body = JSON.stringify(data);
            }

            return fetch(url, options).then(function (res) {
                return res.text().then(function (raw) {
                    var json = {};
                    try {
                        json = raw ? JSON.parse(raw) : {};
                    } catch (err) {
                        json = {};
                    }

                    if (!res.ok) {
                        var message = (json && json.error && json.error.message) || json.message || t('error', 'Request failed.');
                        throw new Error(message);
                    }

                    return json;
                });
            });
        }

        function money(value, currency) {
            var amount = Number(value || 0);
            return amount.toFixed(2) + ' ' + String(currency || seBookingBooking.currency || 'USD');
        }

        function setLoading(isLoading) {
            var node = $('.se-booking-loading');
            if (!node) {
                return;
            }
            node.hidden = !isLoading;
        }

        function setError(message) {
            var node = $('.se-booking-error');
            if (!node) {
                return;
            }
            if (!message) {
                node.hidden = true;
                node.textContent = '';
                return;
            }
            node.textContent = message;
            node.hidden = false;
        }

        function todayString() {
            var now = new Date();
            return now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
        }

        function serviceById(serviceId) {
            var target = Number(serviceId || 0);
            for (var i = 0; i < services.length; i++) {
                if (Number(services[i].id || 0) === target) {
                    return services[i];
                }
            }
            return null;
        }

        function staffById(staffId) {
            var target = Number(staffId || 0);
            for (var i = 0; i < state.staff.length; i++) {
                if (Number(state.staff[i].id || 0) === target) {
                    return state.staff[i];
                }
            }
            return null;
        }

        function selectedService() {
            return serviceById(state.serviceId);
        }

        function selectedLocation() {
            return state.location;
        }

        function selectedStaff() {
            return staffById(state.staffId);
        }

        function setStep(step) {

			var previousStep = state.step;

			state.step = step;

			$all('.se-booking-stage').forEach(function (panel) {
				panel.hidden = String(panel.getAttribute('data-panel')) !== String(step);
			});

			// Sidebar step to highlight
			var activeStep = step;

			$all('.se-booking-step').forEach(function (item) {

				var itemStep = Number(item.getAttribute('data-step') || 0);

				item.classList.toggle('is-current', itemStep === activeStep);
				item.classList.toggle('is-complete', itemStep < activeStep);

			});

			setError('');

			/*
			 * Scroll to the top of the booking wizard after
			 * moving to a different step.
			 *
			 * Do not scroll during the initial setStep(1).
			 */
			if (previousStep !== step) {

				// Remove focus from the clicked button so the browser
				// does not restore its previous scroll position.
				if (
					document.activeElement &&
					app.contains(document.activeElement) &&
					typeof document.activeElement.blur === 'function'
				) {
					document.activeElement.blur();
				}

				window.setTimeout(function () {

					var scrollTarget = app.querySelector('.se-booking-steps');

					if (!scrollTarget) {
						scrollTarget = app;
					}

					scrollTarget.scrollIntoView({
						behavior: 'smooth',
						block: 'start'
					});

				}, 50);
			}
		}

        // Extension steps between Customer (6) and Confirm (8) that apply to the
        // current selection, in step order.
        function activeExtraSteps() {
            var service = selectedService();
            return extraSteps.filter(function (extra) {
                return !!extra.isActive(service, state);
            }).map(function (extra) {
                return extra.step;
            }).sort(function (a, b) {
                return a - b;
            });
        }

        function updateStepVisibility() {
            var active = activeExtraSteps();

            extraSteps.forEach(function (extra) {
                var label = $('.se-booking-step[data-step="' + extra.step + '"]');
                if (label) {
                    label.hidden = active.indexOf(extra.step) === -1;
                }
            });

            numberSteps();

            var confirmBack = $('#se_booking_confirm_back');
            if (confirmBack) {
                confirmBack.setAttribute('data-back', String(active.length ? active[active.length - 1] : 6));
            }
        }

        // Next step after `step` (Customer or an extension step): the next
        // active extension step, or the confirmation.
        function continueAfter(step) {
            var next = activeExtraSteps().filter(function (candidate) {
                return candidate > step;
            })[0];
            if (!next) {
                goToConfirmation();
                return;
            }
            setStep(next);
            extraSteps.forEach(function (extra) {
                if (extra.step === next && typeof extra.onEnter === 'function') {
                    extra.onEnter(selectedService(), state);
                }
            });
        }

        function filterRequest(kind, data) {
            requestFilters.forEach(function (filter) {
                var result = filter(kind, data, state);
                if (result && typeof result === 'object') {
                    data = result;
                }
            });
            return data;
        }

        function runValidators() {
            validators.forEach(function (validator) {
                validator(selectedService(), state);
            });
        }

        function notifyServiceChange() {
            serviceChangeListeners.forEach(function (listener) {
                listener(selectedService(), state);
            });
        }

        // Number the visible step labels 1, 2, 3... in page order.
        function numberSteps() {
            var number = 0;
            $all('.se-booking-step').forEach(function (item) {
                if (item.hidden) {
                    return;
                }
                number++;
                item.textContent = number + '. ' + String(item.getAttribute('data-label') || item.textContent || '').replace(/^\s*\d+\.\s*/, '');
            });
        }

        function updateSidebar() {
            var service = selectedService();
            var location = selectedLocation();
            var staff = selectedStaff();

            $('#se_booking_summary_location').textContent = location ? String(location.name || '-') : '-';
            $('#se_booking_summary_service').textContent = service ? String(service.name || '-') : '-';
            $('#se_booking_summary_staff').textContent = staff ? String(staff.name || '-') : t('staffAny', 'Any available staff');
            $('#se_booking_summary_date').textContent = state.date || '-';
            $('#se_booking_summary_time').textContent = state.slot ? String(state.slot.start_time || '-') + ' - ' + String(state.slot.end_time || '-') : '-';
            $('#se_booking_summary_timezone').textContent = selectedTimezoneLabel();
            // Once the booking exists, the persisted booking financial snapshot
            // is authoritative. The confirmation quote can be older when an
            // addon updates the final quote immediately before creation.
            var sidebarFinancial = state.booking ? state.booking.financial : state.quote;
            $('#se_booking_summary_total').textContent = financialTotal(sidebarFinancial, state.booking ? state.booking.currency : seBookingBooking.currency);
        }

        function resetBookingState() {
            state.booking = null;
            state.paymentRendered = false;
            $('#se_booking_payment_box').hidden = true;
            $('#se_booking_payment_buttons').innerHTML = '';
            $('#se_booking_payment_methods').hidden = true;
            $('#se_booking_payment_method_note').textContent = '';
            $('#se_booking_booking_number').textContent = '-';
            $('#se_booking_booking_amount').textContent = '-';
            $('#se_booking_lock_expiry').textContent = '-';
        }

        function resetAfterLocation() {
            state.serviceId = 0;
            state.staffId = 0;
            state.staff = [];
            state.date = '';
            state.slot = null;
            state.quote = null;
            resetBookingState();
            renderServices();
            renderStaff();
            renderSlots([]);
            updateStepVisibility();
            updateSidebar();
            notifyServiceChange();
        }

        function resetAfterService() {
            state.staffId = 0;
            state.staff = [];
            state.date = '';
            state.slot = null;
            state.quote = null;
            resetBookingState();
            renderStaff();
            renderSlots([]);
            updateStepVisibility();
            updateSidebar();
            notifyServiceChange();
        }

        function resetAfterStaff() {
            state.date = '';
            state.slot = null;
            state.quote = null;
            resetBookingState();
            renderSlots([]);
            updateSidebar();
        }

        function setLocation(location) {
            state.location = location && typeof location === 'object' ? location : null;
            state.locationId = state.location ? Number(state.location.id || 0) : 0;
            resetAfterLocation();
        }

        function chooseService(serviceId) {
            state.serviceId = Number(serviceId || 0);
            resetAfterService();
            renderServices();
        }

        function chooseStaff(staffId) {
            state.staffId = Number(staffId || 0);
            resetAfterStaff();
            renderStaff();
        }

        function chooseSlot(slot) {
            if (slot && slot.date) {
                state.date = String(slot.date);
                syncDateInputs();
            }
            state.slot = slot;
            state.quote = slot;
            resetBookingState();
            if (state.flexibleDate && Array.isArray(state.flexibleAvailability)) {
                updateFlexibleSlotSelection();
            } else {
                renderSlots(state.lastSlots || []);
            }
            updateSidebar();
        }

        function filteredServices() {
            return services.filter(function (service) {
                return serviceFilters.every(function (filter) {
                    return !!filter(service, state);
                });
            });
        }

        function renderServices() {
			var wrap = $('#se_booking_services');
			var rows = filteredServices();

			if (!wrap) {
				return;
			}

			if (!rows.length) {
				wrap.innerHTML =
					'<div class="se-booking-inline-note">' +
						escapeHtml(noServicesMessage || t('noServices', 'No services are available for booking yet.')) +
					'</div>';

				$('#se_booking_to_staff').disabled = true;
				return;
			}

			wrap.innerHTML = rows.map(function (service) {
				var selected = Number(state.serviceId) === Number(service.id || 0);

				var duration = Number(
					service.duration_minutes ||
					service.slot_interval_minutes ||
					0
				);

				var price = money(
					service.base_price || 0,
					seBookingBooking.currency
				);

				return '' +
					'<button type="button" ' +
						'class="se-booking-choice-card se-booking-service-card' +
							(selected ? ' is-selected' : '') +
						'" ' +
						'data-service-id="' + escapeHtml(service.id) + '">' +

						'<div class="se-booking-service-card-head">' +

							'<div class="se-booking-service-title-wrap">' +
								'<span class="se-booking-service-title-icon" aria-hidden="true">' +
									'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">' +
										'<path d="M4 19.5V5.5A2.5 2.5 0 0 1 6.5 3H20v16H6.5A2.5 2.5 0 0 0 4 21V19.5Z"></path>' +
										'<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path>' +
									'</svg>' +
								'</span>' +

								'<h4>' +
									escapeHtml(service.name || '') +
								'</h4>' +
							'</div>' +

							'<span class="se-booking-service-check" aria-hidden="true">' +
								'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">' +
									'<path d="m5 12 4.5 4.5L19 7"></path>' +
								'</svg>' +
							'</span>' +

						'</div>' +

						'<p class="se-booking-service-description">' +
							escapeHtml(service.description || '') +
						'</p>' +

						'<div class="se-booking-service-meta">' +

							'<span class="se-booking-service-meta-item se-booking-service-price">' +
								'<span class="se-booking-service-meta-icon" aria-hidden="true">' +
									'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">' +
										'<path d="M12 3v18"></path>' +
										'<path d="M17 7.5C17 5.8 15.2 5 12.8 5H11c-2.2 0-4 1-4 3s1.8 3 4 3h2c2.2 0 4 1 4 3s-1.8 3-4 3H11c-2.4 0-4-1-4-2.5"></path>' +
									'</svg>' +
								'</span>' +
								'<span>' +
									escapeHtml(t('priceFromLabel', 'From')) +
									' ' +
									escapeHtml(price) +
								'</span>' +
							'</span>' +

							'<span class="se-booking-service-meta-item">' +
								'<span class="se-booking-service-meta-icon" aria-hidden="true">' +
									'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">' +
										'<circle cx="12" cy="12" r="8.5"></circle>' +
										'<path d="M12 7v5l3 2"></path>' +
									'</svg>' +
								'</span>' +
								'<span>' +
									escapeHtml(t('durationLabel', 'Duration')) +
									': ' +
									escapeHtml(duration) +
									'm' +
								'</span>' +
							'</span>' +

							serviceMetaRenderers.map(function (render) {
								return String(render(service) || '');
							}).join('') +

						'</div>' +

					'</button>';
			}).join('');

			$('#se_booking_to_staff').disabled = !state.serviceId;

			Array.prototype.forEach.call(
				wrap.querySelectorAll('[data-service-id]'),
				function (button) {
					button.addEventListener('click', function () {
						chooseService(
							button.getAttribute('data-service-id')
						);
					});
				}
			);
		}
        
		function renderStaff() {
			var wrap = $('#se_booking_staff');

			if (!wrap) {
				return;
			}

			var cards = [
				'' +
				'<button type="button" ' +
					'class="se-booking-choice-card se-booking-staff-card' +
						(0 === Number(state.staffId) ? ' is-selected' : '') +
					'" ' +
					'data-staff-id="0">' +

					'<div class="se-booking-staff-card-head">' +

						'<div class="se-booking-staff-title-wrap">' +
							'<span class="se-booking-staff-title-icon" aria-hidden="true">' +
								'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">' +
									'<circle cx="12" cy="8" r="3.2"></circle>' +
									'<path d="M5 20c.7-4 3-6 7-6s6.3 2 7 6"></path>' +
								'</svg>' +
							'</span>' +

							'<h4>' +
								escapeHtml(t('staffAny', 'Any available staff')) +
							'</h4>' +
						'</div>' +

						'<span class="se-booking-staff-check" aria-hidden="true">' +
							'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">' +
								'<path d="m5 12 4.5 4.5L19 7"></path>' +
							'</svg>' +
						'</span>' +

					'</div>' +

					'<p class="se-booking-staff-description">' +
						escapeHtml(
							t(
								'staffAnyDescription',
								'SE Booking will assign any staff member available for your selected slot.'
							)
						) +
					'</p>' +

				'</button>'
			];

			state.staff.forEach(function (staff) {
				var selected =
					Number(state.staffId) === Number(staff.id || 0);

				var name = String(staff.name || '').trim();
				var role = String(staff.role || '').trim();
				var phone = String(staff.phone || '').trim();
				var email = String(staff.email || '').trim();

				cards.push(
					'' +
					'<button type="button" ' +
						'class="se-booking-choice-card se-booking-staff-card' +
							(selected ? ' is-selected' : '') +
						'" ' +
						'data-staff-id="' + escapeHtml(staff.id) + '">' +

						'<div class="se-booking-staff-card-head">' +

							'<div class="se-booking-staff-title-wrap">' +
								'<span class="se-booking-staff-title-icon" aria-hidden="true">' +
									'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">' +
										'<circle cx="12" cy="8" r="3.2"></circle>' +
										'<path d="M5 20c.7-4 3-6 7-6s6.3 2 7 6"></path>' +
									'</svg>' +
								'</span>' +

								'<h4>' +
									escapeHtml(name) +
								'</h4>' +
							'</div>' +

							'<span class="se-booking-staff-check" aria-hidden="true">' +
								'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">' +
									'<path d="m5 12 4.5 4.5L19 7"></path>' +
								'</svg>' +
							'</span>' +

						'</div>' +

						(role ?
							'<p class="se-booking-staff-role">' +
								escapeHtml(role) +
							'</p>'
						: '') +

						'<div class="se-booking-staff-meta">' +

							(phone ?
								'<span class="se-booking-staff-meta-item">' +
									'<span class="se-booking-staff-meta-icon" aria-hidden="true">' +
										'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">' +
											'<path d="M6.5 3.5h3l1.5 4-2 1.5c1 2.2 2.8 4 5 5l1.5-2 4 1.5v3c0 1-1 1.5-2.5 1.5C10.5 18 6 13.5 4.5 7c0-1.5.5-2.5 2-3.5Z"></path>' +
										'</svg>' +
									'</span>' +
									'<span>' +
										escapeHtml(phone) +
									'</span>' +
								'</span>'
							: '') +

							(email ?
								'<span class="se-booking-staff-meta-item">' +
									'<span class="se-booking-staff-meta-icon" aria-hidden="true">' +
										'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">' +
											'<rect x="3" y="5" width="18" height="14" rx="2"></rect>' +
											'<path d="m4 7 8 6 8-6"></path>' +
										'</svg>' +
									'</span>' +
									'<span class="se-booking-staff-email">' +
										escapeHtml(email) +
									'</span>' +
								'</span>'
							: '') +

						'</div>' +

					'</button>'
				);
			});

			wrap.innerHTML = cards.join('');

			Array.prototype.forEach.call(
				wrap.querySelectorAll('[data-staff-id]'),
				function (button) {
					button.addEventListener('click', function () {
						chooseStaff(
							button.getAttribute('data-staff-id')
						);
					});
				}
			);
		}

        function renderSlots(slots, target) {
			var wrap = target || $('#se_booking_slots');

			if (!wrap) {
				return;
			}

            if (!target) {
                wrap.classList.remove('se-booking-flexible-slots');
            }

			if (!target) {
				state.lastSlots = Array.isArray(slots) ? slots.slice() : [];
			}

			if (!Array.isArray(slots) || !slots.length) {
				wrap.innerHTML =
					'<div class="se-booking-inline-note">' +
						escapeHtml(t('noSlots', 'No time slots are available for the selected date.')) +
					'</div>';

				$('#se_booking_to_customer').disabled = true;
				return;
			}

			wrap.innerHTML = slots.map(function (slot, index) {

				var available = Number(slot.available || 0) === 1;

				var selected =
					state.slot &&
					String(state.slot.date || state.date) === String(slot.date || state.date) &&
					String(state.slot.start_time) === String(slot.start_time) &&
					String(state.slot.end_time) === String(slot.end_time);

				var pricing = slot.pricing || {};

				var startTime = String(slot.start_time || '');
				var endTime = String(slot.end_time || '');

				var price = pricing.total !== undefined
					? money(pricing.total, seBookingBooking.currency)
					: '';

				var statusText = available
					? t('slotAvailableLabel', 'Available')
					: t('slotUnavailableLabel', 'Unavailable');

				/*
				 * Main time icon
				 */
				var clockIcon =
					'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">' +
						'<circle cx="12" cy="12" r="9"></circle>' +
						'<path d="M12 7v5l3 2"></path>' +
					'</svg>';

				/*
				 * Price icon
				 */
				var priceIcon =
					'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">' +
						'<path d="M20 12.5 11.5 21H5v-6.5L13.5 6H20v6.5Z"></path>' +
						'<circle cx="16.5" cy="9.5" r="1"></circle>' +
					'</svg>';

				/*
				 * Availability icon
				 */
				var statusIcon = available
					? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">' +
						'<path d="m5 12 4.5 4.5L19 7"></path>' +
					  '</svg>'
					: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">' +
						'<circle cx="12" cy="12" r="9"></circle>' +
						'<path d="M8 8l8 8M16 8l-8 8"></path>' +
					  '</svg>';

				/*
				 * Selected check
				 */
				var checkIcon =
					'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true">' +
						'<path d="m5 12 4.5 4.5L19 7"></path>' +
					'</svg>';

				return '' +
					'<button type="button" ' +
						'class="se-booking-slot-card se-booking-time-card' +
							(selected ? ' is-selected' : '') +
							(!available ? ' is-unavailable' : '') +
						'" ' +
						'data-slot-index="' + escapeHtml(index) + '" ' +
						'data-slot-date="' + escapeHtml(String(slot.date || state.date || '')) + '" ' +
						'data-slot-start-time="' + escapeHtml(startTime) + '" ' +
						'data-slot-end-time="' + escapeHtml(endTime) + '" ' +
						(!available ? 'disabled' : '') +
					'>' +

						'<div class="se-booking-slot-card-head">' +

							'<div class="se-booking-slot-title-wrap">' +

								'<span class="se-booking-slot-title-icon">' +
									clockIcon +
								'</span>' +

								'<div class="se-booking-slot-time-wrap">' +

									'<h4>' +
										escapeHtml(startTime) +
									'</h4>' +

									'<p class="se-booking-slot-duration">' +
										escapeHtml(startTime + ' - ' + endTime) +
									'</p>' +

								'</div>' +

							'</div>' +

							'<span class="se-booking-slot-check">' +
								checkIcon +
							'</span>' +

						'</div>' +

						'<div class="se-booking-slot-details">' +

							(price ?
								'<div class="se-booking-slot-detail">' +
									'<span class="se-booking-slot-detail-icon">' +
										priceIcon +
									'</span>' +
									'<span class="se-booking-slot-detail-text">' +
										escapeHtml(price) +
									'</span>' +
								'</div>'
							: '') +

							'<div class="se-booking-slot-detail se-booking-slot-status ' +
								(available ? 'is-available' : 'is-unavailable') +
							'">' +

								'<span class="se-booking-slot-detail-icon">' +
									statusIcon +
								'</span>' +

								'<span class="se-booking-slot-detail-text">' +
									escapeHtml(statusText) +
								'</span>' +

							'</div>' +

						'</div>' +

					'</button>';
			}).join('');

			$('#se_booking_to_customer').disabled = !state.slot;

			Array.prototype.forEach.call(
				wrap.querySelectorAll('[data-slot-index]'),
				function (button) {

					button.addEventListener('click', function (event) {
						event.stopPropagation();

						var rawIndex = button.getAttribute('data-slot-index');
						var index = rawIndex === null ? -1 : Number(rawIndex);

						if (index >= 0 && slots[index]) {
							chooseSlot(slots[index]);

							$('#se_booking_to_customer').disabled = false;
						}
					});
				}
			);
		}

        function updateFlexibleSlotSelection() {
            var wrap = $('#se_booking_slots');
            if (!wrap || !state.slot) {
                return;
            }

            Array.prototype.forEach.call(
                wrap.querySelectorAll('[data-slot-index]'),
                function (button) {
                    var isSelected =
                        String(button.getAttribute('data-slot-date') || '') === String(state.slot.date || state.date || '') &&
                        String(button.getAttribute('data-slot-start-time') || '') === String(state.slot.start_time || '') &&
                        String(button.getAttribute('data-slot-end-time') || '') === String(state.slot.end_time || '');

                    button.classList.toggle('is-selected', isSelected);
                }
            );
        }

        function syncDateInputs() {
            var datePicker = $('#se_booking_date_picker');
            var slotDatePicker = $('#se_booking_slot_date_picker');
            if (datePicker) {
                datePicker.value = state.date;
            }
            if (slotDatePicker) {
                slotDatePicker.value = state.date;
            }
        }

        function addCalendarDays(date, days) {
            var parts = String(date || '').split('-');
            if (parts.length !== 3) {
                return '';
            }
            var value = new Date(Date.UTC(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2])));
            if (isNaN(value.getTime())) {
                return '';
            }
            value.setUTCDate(value.getUTCDate() + Number(days || 0));
            return value.getUTCFullYear() + '-' + String(value.getUTCMonth() + 1).padStart(2, '0') + '-' + String(value.getUTCDate()).padStart(2, '0');
        }

        function formatBookingDate(date) {
            var parts = String(date || '').split('-');
            if (parts.length !== 3) {
                return String(date || '');
            }
            var value = new Date(Date.UTC(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2])));
            if (isNaN(value.getTime())) {
                return String(date || '');
            }
            return value.toLocaleDateString(undefined, {
                year: 'numeric',
                month: 'long',
                day: 'numeric',
                timeZone: 'UTC',
            });
        }

        function closeFlexibleAccordion(accordion) {
            if (!accordion || !accordion.open) {
                return;
            }

            accordion.classList.remove('is-open');
            accordion.classList.add('is-closing');
            window.clearTimeout(accordion.seFlexibleCloseTimer);
            accordion.seFlexibleCloseTimer = window.setTimeout(function () {
                if (accordion.classList.contains('is-closing')) {
                    accordion.open = false;
                    accordion.classList.remove('is-closing');
                }
            }, 220);
        }

        function openFlexibleAccordion(accordion, wrap) {
            if (!accordion || !wrap) {
                return;
            }

            Array.prototype.forEach.call(
                wrap.querySelectorAll('.se-booking-flexible-date-accordion'),
                function (otherAccordion) {
                    if (otherAccordion !== accordion) {
                        closeFlexibleAccordion(otherAccordion);
                    }
                }
            );

            window.clearTimeout(accordion.seFlexibleCloseTimer);
            accordion.classList.remove('is-closing');
            accordion.open = true;
            window.requestAnimationFrame(function () {
                accordion.classList.add('is-open');
            });
        }

        function bindFlexibleAccordions(wrap) {
            var selectedDate = state.slot ? String(state.slot.date || state.date || '') : '';
            var selectedAccordion = null;

            Array.prototype.forEach.call(
                wrap.querySelectorAll('.se-booking-flexible-date-accordion'),
                function (accordion) {
                    if (selectedDate && selectedDate === String(accordion.getAttribute('data-flexible-date') || '')) {
                        selectedAccordion = accordion;
                    }

                    var summary = accordion.querySelector('summary');
                    if (!summary) {
                        return;
                    }

                    summary.addEventListener('click', function (event) {
                        event.preventDefault();
                        event.stopPropagation();

                        if (accordion.classList.contains('is-open') && !accordion.classList.contains('is-closing')) {
                            closeFlexibleAccordion(accordion);
                            return;
                        }

                        openFlexibleAccordion(accordion, wrap);
                    });
                }
            );

            if (selectedAccordion) {
                openFlexibleAccordion(selectedAccordion, wrap);
            }
        }

        function renderFlexibleSlots(availabilityList) {
            var wrap = $('#se_booking_slots');
            if (!wrap) {
                return;
            }

            state.flexibleAvailability = Array.isArray(availabilityList) ? availabilityList : [];
            if (!state.flexibleAvailability.length) {
                renderSlots([]);
                return;
            }

            wrap.classList.add('se-booking-flexible-slots');

            var markup = state.flexibleAvailability.map(function (availability, index) {
                var date = String(availability.date || '');
                var heading = escapeHtml(formatBookingDate(date));
                if (0 === index) {
                    return '<section class="se-booking-flexible-date-group se-booking-flexible-date-group-current">' +
                        '<h4 class="se-booking-flexible-date-heading">' + heading + '</h4>' +
                        '<div class="se-booking-slot-grid" data-flexible-slot-group="' + index + '"></div>' +
                    '</section>';
                }
                return '<details class="se-booking-flexible-date-accordion" data-flexible-date="' + escapeHtml(date) + '">' +
                    '<summary><span>' + heading + '</span><span class="se-booking-flexible-date-accordion-icon" aria-hidden="true"></span></summary>' +
                    '<div class="se-booking-flexible-date-accordion-body">' +
                        '<div class="se-booking-slot-grid" data-flexible-slot-group="' + index + '"></div>' +
                    '</div>' +
                '</details>';
            }).join('');

            wrap.innerHTML = markup;
            bindFlexibleAccordions(wrap);
            state.flexibleAvailability.forEach(function (availability, index) {
                var group = wrap.querySelector('[data-flexible-slot-group="' + index + '"]');
                renderSlots(Array.isArray(availability.slots) ? availability.slots : [], group);
            });
            $('#se_booking_to_customer').disabled = !state.slot;
        }

        function loadStaff() {
            if (!state.serviceId) {
                state.staff = [];
                renderStaff();
                return Promise.resolve([]);
            }
            setLoading(true);
            return request('GET', '/staff', {
                service_id: state.serviceId,
                date: state.date,
            }).then(function (payload) {
                state.staff = payloadArray(payload, 'staff');
                renderStaff();
                return state.staff;
            }).catch(function (error) {
                state.staff = [];
                renderStaff();
                throw error;
            }).finally(function () {
                setLoading(false);
            });
        }

        function fullDayClosedError(availability) {
            var error = new Error(String((availability && availability.note) || 'Service is closed on selected date.'));
            error.isFullDayClosed = true;
            return error;
        }

        function loadSlots(dateToLoad) {
            if (!state.serviceId) {
                return Promise.reject(new Error(t('serviceRequired', 'Please select a service.')));
            }
            var requestedDate = String(dateToLoad || state.date || '').trim();
            if (!requestedDate) {
                return Promise.reject(new Error(t('dateRequired', 'Please choose a booking date.')));
            }

            var requestSequence = ++slotLoadSequence;
            var dates = [requestedDate];
            if (state.flexibleDate) {
                for (var offset = 1; offset <= 5; offset++) {
                    dates.push(addCalendarDays(requestedDate, offset));
                }
            }

            setLoading(true);
            return Promise.all(dates.map(function (date) {
                return request('GET', '/availability', filterRequest('availability', {
                service_id: state.serviceId,
                date: date,
                staff_id: state.staffId,
                location_id: state.locationId,
                })).then(function (payload) {
                var data = payloadData(payload);
                    return data && data.availability ? data.availability : data;
                });
            })).then(function (availabilityList) {
                if (requestSequence !== slotLoadSequence) {
                    return null;
                }
                if (!availabilityList) {
                    return [];
                }
                var selectedAvailability = availabilityList[0] || {};
                if (Number(selectedAvailability.is_full_day_closed || 0) === 1) {
                    throw fullDayClosedError(selectedAvailability);
                }

                state.date = requestedDate;
                syncDateInputs();
                state.slot = null;
                state.quote = null;
                state.flexibleAvailability = [];
                if (state.flexibleDate) {
                    var eligibleAvailability = availabilityList.filter(function (availability, index) {
                        return 0 === index || Number((availability && availability.is_full_day_closed) || 0) !== 1;
                    });
                    renderFlexibleSlots(eligibleAvailability);
                    updateSidebar();
                    return eligibleAvailability;
                }
                var availability = selectedAvailability;
                var slots = Array.isArray(availability.slots) ? availability.slots : [];
                renderSlots(slots);
                updateSidebar();
                return slots;
            }).finally(function () {
                if (requestSequence === slotLoadSequence) {
                    setLoading(false);
                }
            });
        }

        function syncQuoteForSelectedSlot() {
            if (!state.slot) {
                return Promise.reject(new Error(t('slotRequired', 'Please choose an available time slot.')));
            }

            setLoading(true);
            return request('GET', '/availability', filterRequest('availability', {
                service_id: state.serviceId,
                date: state.date,
                staff_id: state.staffId,
                location_id: state.locationId,
            })).then(function (payload) {
                var data = payloadData(payload);
				var availability = data && data.availability ? data.availability : data;
				var slots = Array.isArray(availability.slots) ? availability.slots : [];
                var match = null;
                slots.some(function (slot) {
                    if (String(slot.start_time || '') === String(state.slot.start_time || '') && String(slot.end_time || '') === String(state.slot.end_time || '')) {
                        match = slot;
                        return true;
                    }
                    return false;
                });

                if (!match || Number(match.available || 0) !== 1) {
                    throw new Error(t('noSlots', 'No time slots are available for the selected date.'));
                }

                state.slot = match;
                return request('POST', '/bookings/preview', filterRequest('preview', {
                    service_id: state.serviceId,
                    date: state.date,
                    start_time: match.start_time,
                    end_time: match.end_time,
                })).then(function (preview) {
                    state.slot = match;
                    state.quote = preview && (preview.financial || preview.quote) ? (preview.financial || preview.quote) : null;
                    updateSidebar();
                    renderConfirmation();
                    return match;
                });
            }).finally(function () {
                setLoading(false);
            });
        }
        function isValidPhoneNumber(value) {
            var digits = String(value || '').match(/\d/g) || [];
            return /^(?:\+?[0-9]|\()[0-9()\s.-]*$/.test(String(value || '')) && digits.length >= 7 && digits.length <= 15;
        }

        function validateCustomer() {
            var name = String($('#se_booking_customer_name').value || '').trim();
            var email = String($('#se_booking_customer_email').value || '').trim();
            var phone = String($('#se_booking_customer_phone').value || '').trim();
            var notes = String($('#se_booking_customer_notes').value || '').trim();

            if (!name) {
                throw new Error(t('customerNameRequired', 'Customer name is required.'));
            }
            if (!email || !/^\S+@\S+\.\S+$/.test(email)) {
                throw new Error(t('customerEmailRequired', 'A valid customer email is required.'));
            }
            if (!phone || !isValidPhoneNumber(phone)) {
                throw new Error(t('customerPhoneRequired', 'A valid phone number is required.'));
            }

            state.customer = {
                name: name,
                email: email,
                phone: phone,
                notes: notes,
            };
        }

        function renderPaymentMethods() {
            var methodsWrap = $('#se_booking_payment_methods');
            var methodNote = $('#se_booking_payment_method_note');
            if (!methodsWrap || !methodNote) {
                return;
            }

            var methods = availablePaymentMethods();
            if (isZeroTotal(state.quote)) {
                state.paymentMethod = 'no_payment_required';
                methodsWrap.hidden = false;
                $('#se_booking_payment_box').hidden = true;
                $('#se_booking_payment_method_grid').innerHTML = '';
                methodNote.textContent = t('noPaymentRequired', 'No payment is required for this booking. Total: %s.').replace('%s', financialTotal(state.quote, seBookingBooking.currency));
                $('#se_booking_submit_booking').textContent = t('reserveBooking', 'Confirm Booking');
                return;
            }
            state.paymentMethod = normalizePaymentMethod(state.paymentMethod || defaultPaymentMethod);
            methodsWrap.hidden = false;
            var grid = $('#se_booking_payment_method_grid');
            if (grid) {
                grid.innerHTML = paymentMethods.map(function (descriptor) {
                    var id = String((descriptor && descriptor.id) || '');
                    var label = String((descriptor && descriptor.label) || id);
                    var selected = id === state.paymentMethod ? ' checked' : '';
                    return '<label class="se-booking-payment-choice' + (id === state.paymentMethod ? ' is-selected' : '') + '"><input type="radio" name="se_booking_payment_method" value="' + escapeHtml(id) + '"' + selected + ' /><span>' + escapeHtml(label) + '</span></label>';
                }).join('');
            }

            var handler = paymentHandler(state.paymentMethod);
            if (handler) {
                methodNote.textContent = handler.note ? String(handler.note) : t('continueToPayment', 'Continue');
                $('#se_booking_submit_booking').textContent = handler.submitLabel ? String(handler.submitLabel) : t('payNowLabel', 'Pay Now');
                return;
            }

            if ('pay_at_location' === state.paymentMethod) {
                methodNote.textContent = t('payAtLocationHelp', 'Your booking will be confirmed now and payment will be collected at the location.');
                $('#se_booking_submit_booking').textContent = t('payAtLocationLabel', 'Pay at Location');
                return;
            }

            methodNote.textContent = t('manualPendingHelp', 'Your booking will stay pending until payment is completed.');
            $('#se_booking_submit_booking').textContent = t('manualLabel', 'Reserve Now');
        }

        function renderConfirmation() {
            var service = selectedService();
            var location = selectedLocation();
            var staff = selectedStaff();
            var summary = $('#se_booking_confirm_summary');
            var note = $('#se_booking_quote_note');
            var total = financialTotal(state.quote, seBookingBooking.currency);

			var rows = [
				{ label: t('labelLocation', 'Location'), value: location ? location.name : '-' },
				{ label: t('labelService', 'Service'), value: service ? service.name : '-' },
				{ label: t('labelStaff', 'Staff'), value: staff ? staff.name : t('staffAny', 'Any available staff') },
				{ label: t('labelDate', 'Date'), value: state.date || '-' },
				{ label: t('labelTime', 'Time'), value: state.slot ? String(state.slot.start_time || '-') + ' - ' + String(state.slot.end_time || '-') : '-' },
				{ label: t('labelTimezone', 'Timezone'), value: selectedTimezoneLabel() },
				{ label: t('labelCustomer', 'Customer'), value: state.customer.name || '-' }
			];

			confirmationRowRenderers.forEach(function (render) {
				var extraRows = render(service, state);
				if (Array.isArray(extraRows)) {
					extraRows.forEach(function (row) {
						if (row && row.label) {
							rows.push({ label: String(row.label), value: String(row.value === undefined ? '-' : row.value) });
						}
					});
				}
			});

			rows.push({ label: t('labelTotal', 'Total'), value: total });

            summary.innerHTML = rows.map(function (row) {
                return '<div class="se-booking-confirm-item"><span>' + escapeHtml(row.label) + '</span><strong>' + escapeHtml(row.value) + '</strong></div>';
            }).join('');

            var lineNotes = financialLineNotes(state.quote);
            if (lineNotes.length) {
                note.hidden = false;
                note.textContent = lineNotes.join(' ');
            } else {
                note.hidden = true;
                note.textContent = '';
            }

            renderPaymentMethods();
        }

        function createBooking() {
            var method = normalizePaymentMethod(state.paymentMethod);

            return request('POST', '/book', filterRequest('book', {
                service_id: state.serviceId,
                staff_id: state.staffId,
                location_id: state.locationId,
                date: state.date,
                start_time: state.slot ? state.slot.start_time : '',
                end_time: state.slot ? state.slot.end_time : '',
                customer_name: state.customer.name,
                customer_email: state.customer.email,
                customer_phone: state.customer.phone,
                notes: state.customer.notes,
                payment_method: method,
            })).then(function (payload) {
                var booking = payloadBooking(payload);
                state.booking = {
                    booking_id: Number(booking.booking_id || 0),
                    booking_number: String(booking.booking_number || ''),
                    booking_uid: String(booking.booking_uid || ''),
                    staff_id: Number(booking.staff_id || 0),
                    total: Number(booking.total || 0),
                    currency: String(booking.currency || seBookingBooking.currency || 'USD'),
                    financial: booking.financial || null,
                    status: String(booking.status || t('pendingStatus', 'pending')),
                    lifecycle_status: String(booking.lifecycle_status || booking.status || t('pendingStatus', 'pending')),
                    payment_status: String(booking.payment_status || t('pendingStatus', 'pending')),
                    payment_method: String(booking.payment_method || method),
                    lock_expires_at_utc: String(booking.lock_expires_at_utc || ''),
                    display_timezone: String(booking.display_timezone || (selectedLocation() && selectedLocation().timezone) || ''),
                    timezone_label: String(booking.timezone_label || selectedTimezoneLabel()),
                    checkout_token: String(booking.checkout_token || ''),
                };
                if (state.booking.staff_id > 0 && 0 === Number(state.staffId || 0)) {
                    state.staffId = state.booking.staff_id;
                }
                state.paymentMethod = normalizePaymentMethod(state.booking.payment_method);
                state.paymentRendered = false;
                updateSidebar();
                $('#se_booking_booking_number').textContent = state.booking.booking_number || '-';
                $('#se_booking_booking_amount').textContent = financialTotal(state.booking.financial, state.booking.currency) !== '-' ? financialTotal(state.booking.financial, state.booking.currency) : money(state.booking.total, state.booking.currency);
                $('#se_booking_lock_expiry').textContent = state.booking.lock_expires_at_utc
                    ? formatUtcInTimezone(state.booking.lock_expires_at_utc, state.booking.display_timezone) + ' (' + state.booking.timezone_label + ')'
                    : '-';
                return state.booking;
            });
        }

        /*
         * Payment handler extension point.
         *
         * A payment provider's own script registers a handler for its method id
         * (the `id` of an entry in seBookingBooking.paymentMethods):
         *
         *   window.seBookingPaymentHandlers = window.seBookingPaymentHandlers || {};
         *   window.seBookingPaymentHandlers.my_gateway = {
         *       submitLabel: 'Pay Now',          // optional submit button text
         *       note: 'Continue to payment.',    // optional text under the method list
         *       render: function (ctx) { ... }   // required
         *   };
         *
         * After the pending booking is created, render(ctx) is called once with:
         *   ctx.container    element to draw the pay button/form into
         *   ctx.booking      { booking_id, checkout_token, total, currency, financial, ... }
         *   ctx.method       the payment method descriptor (id, label, supports, client_config)
         *   ctx.bootstrap    the seBookingBooking object (see `extensions` for add-on data)
         *   ctx.request(httpMethod, path, data)  REST helper for se-booking/v1, returns a Promise
         *   ctx.complete()   call once the provider confirmed payment; shows the success step
         *   ctx.fail(message) show an error and allow render() to run again
         *   ctx.setError(message), ctx.setLoading(bool), ctx.t(key, fallback)
         * Methods without a handler behave like "Reserve Now": the booking is shown as pending.
         */
        function paymentHandler(methodId) {
            var handlers = window.seBookingPaymentHandlers;
            var handler = handlers && typeof handlers === 'object' ? handlers[String(methodId || '')] : null;
            return handler && typeof handler.render === 'function' ? handler : null;
        }

        function paymentMethodDescriptor(methodId) {
            var found = null;
            paymentMethods.some(function (method) {
                if (method && String(method.id || '') === String(methodId || '')) {
                    found = method;
                    return true;
                }
                return false;
            });
            return found || { id: String(methodId || ''), label: String(methodId || ''), supports: [], client_config: {} };
        }

        function renderPaymentHandler() {
            if (!state.booking || !state.booking.booking_id) {
                return;
            }
            var methodId = normalizePaymentMethod(state.paymentMethod);
            var handler = paymentHandler(methodId);
            var paymentBox = $('#se_booking_payment_box');
            if (!handler) {
                paymentBox.hidden = true;
                return;
            }

            paymentBox.hidden = false;
            if (state.paymentRendered) {
                return;
            }

            var container = $('#se_booking_payment_buttons');
            container.innerHTML = '';
            state.paymentRendered = true;
            try {
                handler.render({
                    app: app,
                    container: container,
                    booking: state.booking,
                    method: paymentMethodDescriptor(methodId),
                    bootstrap: seBookingBooking,
                    request: request,
                    t: t,
                    setError: setError,
                    setLoading: setLoading,
                    complete: function () {
                        state.booking.status = 'confirmed';
                        state.booking.lifecycle_status = 'confirmed';
                        state.booking.payment_status = 'paid';
                        showSuccess();
                    },
                    fail: function (message) {
                        state.paymentRendered = false;
                        setError(message || t('paymentFailed', 'Payment failed.'));
                    },
                });
            } catch (error) {
                state.paymentRendered = false;
                setError((error && error.message) || t('paymentFailed', 'Payment failed.'));
            }
        }
        function showSuccess() {
            var service = selectedService();
            var location = selectedLocation();
            var staff = selectedStaff();
            var total = state.booking ? (financialTotal(state.booking.financial, state.booking.currency) !== '-' ? financialTotal(state.booking.financial, state.booking.currency) : money(state.booking.total, state.booking.currency)) : '-';
            var confirmed = isConfirmedBooking();
            var status = confirmed ? t('confirmedStatus', 'confirmed') : t('pendingStatus', 'pending');

            app.querySelectorAll('.se-booking-stage').forEach(function (panel) {
                panel.hidden = panel.getAttribute('data-panel') !== 'success';
            });
            app.querySelectorAll('.se-booking-step').forEach(function (node) {
                node.classList.remove('is-current');
                node.classList.add('is-complete');
            });

            $('#se_booking_success_message').textContent = confirmed && state.booking && 'not_required' === String(state.booking.payment_status || '') ? t('noPaymentRequired', 'No payment is required for this booking. Total: %s.').replace('%s', total) : (confirmed ? t('confirmationHelp', 'Keep your booking number for check-in and support.') : t('manualPendingMessage', 'Your booking is pending. Please complete payment or contact the business before the lock expires.'));
            $('#se_booking_success_booking_number').textContent = state.booking ? state.booking.booking_number : '-';
            $('#se_booking_success_status').textContent = status;
            $('#se_booking_success_location').textContent = location ? location.name : '-';
            $('#se_booking_success_service').textContent = service ? service.name : '-';
            $('#se_booking_success_staff').textContent = staff ? staff.name : t('staffAny', 'Any available staff');
            $('#se_booking_success_date').textContent = state.date || '-';
            $('#se_booking_success_time').textContent = state.slot ? String(state.slot.start_time || '-') + ' - ' + String(state.slot.end_time || '-') : '-';
            $('#se_booking_success_timezone').textContent = state.booking && state.booking.timezone_label ? state.booking.timezone_label : selectedTimezoneLabel();
            $('#se_booking_success_total').textContent = total;
        }

        function goToConfirmation() {
			try {
				validateCustomer();
				runValidators();
			} catch (error) {
				setError(error.message || t('error', 'Request failed.'));
				return;
			}

			syncQuoteForSelectedSlot().then(function () {

				renderConfirmation();
				setStep(8);

			}).catch(function (error) {
				setError(error.message || t('availabilityFailed', 'Unable to fetch availability.'));
				setStep(5);
			});
		}

        function bindEvents() {
            $('#se_booking_to_staff').addEventListener('click', function () {
                if (!state.serviceId) {
                    setError(t('serviceRequired', 'Please select a service.'));
                    return;
                }
                loadStaff().then(function () {
                    setStep(3);
                }).catch(function (error) {
                    setError(error.message || t('staffFailed', 'Unable to load staff availability.'));
                });
            });

            $('#se_booking_to_date').addEventListener('click', function () {
                setStep(4);
            });

            $('#se_booking_load_slots').addEventListener('click', function () {
                state.date = String($('#se_booking_date_picker').value || '').trim();
                state.flexibleDate = !!$('#se_booking_flexible_date').checked;
                if (!state.date) {
                    setError(t('dateRequired', 'Please choose a booking date.'));
                    return;
                }
                syncDateInputs();
                loadSlots().then(function () {
                    setStep(5);
                }).catch(function (error) {
                    setError(error.message || t('availabilityFailed', 'Unable to fetch availability.'));
                });
            });

            $('#se_booking_slot_date_picker').addEventListener('change', function () {
                var date = String($('#se_booking_slot_date_picker').value || '').trim();
                if (!date) {
                    setError(t('dateRequired', 'Please choose a booking date.'));
                    return;
                }
                loadSlots(date).catch(function (error) {
                    syncDateInputs();
                    setError(error.message || t('availabilityFailed', 'Unable to fetch availability.'));
                });
            });

            $('#se_booking_to_customer').addEventListener('click', function () {
                if (!state.slot) {
                    setError(t('slotRequired', 'Please choose an available time slot.'));
                    return;
                }
                setStep(6);
            });

            $('#se_booking_customer_continue').addEventListener('click', function () {
                try {
                    validateCustomer();
                } catch (error) {
                    setError(error.message || t('error', 'Request failed.'));
                    return;
                }
                continueAfter(6);
            });

            $('#se_booking_payment_method_grid').addEventListener('change', function (event) {
                var radio = event.target;
                if (!radio || radio.name !== 'se_booking_payment_method') {
                    return;
                }
                var nextMethod = normalizePaymentMethod(radio.value);
                if (nextMethod === state.paymentMethod) {
                    return;
                }
                state.paymentMethod = nextMethod;
                if (state.booking && state.booking.booking_id) {
                    resetBookingState();
                }
                renderPaymentMethods();
            });

            $('#se_booking_submit_booking').addEventListener('click', function () {
                try {
                    validateCustomer();
                    runValidators();
                } catch (error) {
                    setError(error.message || t('error', 'Request failed.'));
                    return;
                }

                state.paymentMethod = normalizePaymentMethod(state.paymentMethod);
                if (isZeroTotal(state.quote)) {
                    state.paymentMethod = 'no_payment_required';
                }

                if (state.booking && state.booking.booking_id) {
                    if (paymentHandler(state.paymentMethod)) {
                        renderPaymentHandler();
                        return;
                    }
                    showSuccess();
                    return;
                }

                setLoading(true);
                createBooking().then(function () {
                    if (paymentHandler(state.paymentMethod) && !isZeroTotal(state.booking.financial)) {
                        renderPaymentHandler();
                    } else {
                        showSuccess();
                    }
                }).catch(function (error) {
                    setError(error.message || t('bookingFailed', 'Unable to create booking.'));
                }).finally(function () {
                    setLoading(false);
                });
            });

            $('#se_booking_restart').addEventListener('click', function () {
                window.location.reload();
            });

            $all('[data-back]').forEach(function (button) {
                button.addEventListener('click', function () {
                    var target = Number(button.getAttribute('data-back') || 1);
                    setStep(target);
                });
            });
        }

        function init() {
            document.addEventListener('se_booking_coupon_quote_updated', function (event) {
                var detail = event && event.detail ? event.detail : {};
                if (!detail.financial) {
                    return;
                }
                state.quote = detail.financial;
                updateSidebar();
                renderConfirmation();
            });
            state.paymentMethod = normalizePaymentMethod(defaultPaymentMethod);
            $('#se_booking_date_picker').setAttribute('min', todayString());
            $('#se_booking_date_picker').value = todayString();
			$('#se_booking_slot_date_picker').setAttribute('min', todayString());
			$('#se_booking_slot_date_picker').value = todayString();
            state.location = locations.length ? locations[0] : null;
            state.locationId = state.location ? Number(state.location.id || 0) : 0;
            renderServices();
            renderStaff();
            renderSlots([]);
            renderPaymentMethods();
            updateStepVisibility();
            updateSidebar();
            bindEvents();
            firstStep = 2;
            var previousStep = 0;
            $all('.se-booking-stage').forEach(function (panel) {
                var panelStep = Number(panel.getAttribute('data-panel'));
                if (!isNaN(panelStep) && panelStep > 0 && panelStep < 2) {
                    firstStep = Math.min(firstStep, panelStep);
                    previousStep = Math.max(previousStep, panelStep);
                }
            });
            var serviceBack = $('#se_booking_service_back');
            if (serviceBack) {
                serviceBack.hidden = !previousStep;
                serviceBack.setAttribute('data-back', String(previousStep || firstStep));
            }
            state.step = firstStep;
            setStep(firstStep);
        }

        /*
         * API passed to wizard extensions (window.seBookingWizardExtensions):
         *   app, $(selector), $all(selector)  the form root and scoped queries
         *   t(key, fallback), escapeHtml(value), money(amount, currency)
         *   state                  current selections (read only)
         *   services()             bookable services from the bootstrap data
         *   locations()            bookable locations from the bootstrap data
         *   setLocation(location)  choose the booking location (a locations() row,
         *                          or null); clears the service and later picks
         *   addServiceFilter(fn, emptyMessage)  only offer services where
         *                          fn(service, state) is true; emptyMessage replaces the
         *                          "no services" note while filters hide them all
         *   refreshServices()      re-render the service cards
         *   goToStep(step)         show a step (data-panel number)
         *   setError(message)      show or clear ('') the wizard error
         *   addStep({ step, isActive(service, state), onEnter(service, state) })
         *                          a step between Customer (6) and Confirm (8): its
         *                          label shows and Customer's Continue opens it
         *                          only while isActive() is true; onEnter runs
         *                          when the wizard opens it
         *   continueFrom(step)     leave an extension step: the next active step
         *                          or the confirmation (validators run first)
         *   addRequestFilter(fn(kind, data, state))  add fields to the REST data
         *                          of 'availability', 'preview' and 'book'
         *                          requests; return the data
         *   addValidator(fn(service, state))  runs before the confirmation and the
         *                          booking; throw an Error to stop with its message
         *   addServiceMeta(fn(service))  escaped HTML appended to a service card's
         *                          meta row
         *   addConfirmationRows(fn(service, state))  [{ label, value }] shown
         *                          before Total on the confirmation step
         *   onServiceChange(fn(service, state))  after the service (or location)
         *                          selection changed; service may be null
         *   selectedService()      the chosen service row or null
         */
        function wizardApi() {
            return {
                app: app,
                $: $,
                $all: $all,
                t: t,
                escapeHtml: escapeHtml,
                money: money,
                state: state,
                services: function () { return services.slice(); },
                locations: function () { return locations.slice(); },
                setLocation: setLocation,
                addServiceFilter: function (filter, emptyMessage) {
                    if (typeof filter === 'function') {
                        serviceFilters.push(filter);
                    }
                    if (emptyMessage) {
                        noServicesMessage = String(emptyMessage);
                    }
                    renderServices();
                },
                refreshServices: renderServices,
                goToStep: setStep,
                setError: setError,
                addStep: function (extra) {
                    if (!extra || typeof extra.isActive !== 'function' || !(Number(extra.step) > 6 && Number(extra.step) < 8)) {
                        return;
                    }
                    extraSteps.push({ step: Number(extra.step), isActive: extra.isActive, onEnter: extra.onEnter });
                    updateStepVisibility();
                },
                continueFrom: function (step) {
                    continueAfter(Number(step || 6));
                },
                addRequestFilter: function (filter) {
                    if (typeof filter === 'function') {
                        requestFilters.push(filter);
                    }
                },
                addValidator: function (validator) {
                    if (typeof validator === 'function') {
                        validators.push(validator);
                    }
                },
                addServiceMeta: function (render) {
                    if (typeof render === 'function') {
                        serviceMetaRenderers.push(render);
                        renderServices();
                    }
                },
                addConfirmationRows: function (render) {
                    if (typeof render === 'function') {
                        confirmationRowRenderers.push(render);
                    }
                },
                onServiceChange: function (listener) {
                    if (typeof listener === 'function') {
                        serviceChangeListeners.push(listener);
                    }
                },
                selectedService: selectedService,
            };
        }

        init();

        var api = wizardApi();
        Array.prototype.slice.call(extensions).forEach(function (extension) {
            runExtension(extension, api);
        });
        return api;
    }
})();

