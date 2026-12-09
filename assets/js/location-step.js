/**
 * SE Booking: location step of the booking form, shown when the site has more
 * than one location. Plugs into the wizard through window.seBookingWizardExtensions.
 * The step label and panel are printed by SEBookingPro\Frontend\LocationStep (data-step/panel 1).
 */
(function () {
    'use strict';

    var registry = window.seBookingWizardExtensions = window.seBookingWizardExtensions || [];

    registry.push(function (api) {
        if (!api.$('#se_booking_locations')) {
            return;
        }

        var config = (window.seBookingBooking && window.seBookingBooking.extensions && window.seBookingBooking.extensions.locations) || {};
        var strings = config.strings || {};
        var locations = api.locations();

        function s(key, fallback) {
            return strings[key] ? String(strings[key]) : fallback;
        }

        function locationById(locationId) {
            var target = Number(locationId || 0);
            for (var i = 0; i < locations.length; i++) {
                if (Number(locations[i].id || 0) === target) {
                    return locations[i];
                }
            }
            return null;
        }

        function chooseLocation(locationId) {
            api.setLocation(locationById(locationId));
            renderLocations();
            updateLocationContinueButton();
        }

        function updateLocationContinueButton() {
            var button = api.$('#se_booking_to_services');
            if (button) {
                button.disabled = !api.state.locationId;
            }
        }

        function renderLocations() {
			var wrap = api.$('#se_booking_locations');

			if (!wrap) {
				return;
			}

			if (!locations.length) {
				wrap.innerHTML =
					'<div class="se-booking-inline-note">' +
						api.escapeHtml(s('noLocations', 'No locations configured yet.')) +
					'</div>';

				return;
			}

			wrap.innerHTML = locations.map(function (location) {
				var selected = Number(api.state.locationId) === Number(location.id || 0);

				var name = String(location.name || '').trim();
				var address = String(location.address || '').trim();
				var city = String(location.city || '').trim();
				var country = String(location.country || '').trim();

				return '' +
					'<button type="button" ' +
						'class="se-booking-choice-card se-booking-location-card' +
							(selected ? ' is-selected' : '') +
						'" ' +
						'data-location-id="' + api.escapeHtml(location.id) + '">' +

						'<div class="se-booking-location-card-head">' +

							'<div class="se-booking-location-title-wrap">' +
								'<span class="se-booking-location-title-icon" aria-hidden="true">' +
									'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">' +
										'<path d="M12 21s7-6.2 7-11a7 7 0 1 0-14 0c0 4.8 7 11 7 11Z"></path>' +
										'<circle cx="12" cy="10" r="2.5"></circle>' +
									'</svg>' +
								'</span>' +

								'<h4>' +
									api.escapeHtml(name) +
								'</h4>' +
							'</div>' +

							'<span class="se-booking-location-check" aria-hidden="true">' +
								'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">' +
									'<path d="m5 12 4.5 4.5L19 7"></path>' +
								'</svg>' +
							'</span>' +

						'</div>' +

						'<div class="se-booking-location-details">' +

							(address ?
								'<div class="se-booking-location-detail">' +
									'<span class="se-booking-location-detail-icon" aria-hidden="true">' +
										'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">' +
											'<path d="M12 21s7-6.2 7-11a7 7 0 1 0-14 0c0 4.8 7 11 7 11Z"></path>' +
											'<circle cx="12" cy="10" r="2.5"></circle>' +
										'</svg>' +
									'</span>' +
									'<span class="se-booking-location-detail-text">' +
										api.escapeHtml(address) +
									'</span>' +
								'</div>'
							: '') +

							(city ?
								'<div class="se-booking-location-detail">' +
									'<span class="se-booking-location-detail-icon" aria-hidden="true">' +
										'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">' +
											'<path d="M4 21V5l8-3v19"></path>' +
											'<path d="M12 21h8V9l-8-3"></path>' +
											'<path d="M7 8h2M7 12h2M7 16h2M15 12h2M15 16h2"></path>' +
										'</svg>' +
									'</span>' +
									'<span class="se-booking-location-detail-text">' +
										api.escapeHtml(city) +
									'</span>' +
								'</div>'
							: '') +

							(country ?
								'<div class="se-booking-location-detail">' +
									'<span class="se-booking-location-detail-icon" aria-hidden="true">' +
										'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">' +
											'<circle cx="12" cy="12" r="9"></circle>' +
											'<path d="M3 12h18"></path>' +
											'<path d="M12 3c2.5 2.5 3.5 5.5 3.5 9s-1 6.5-3.5 9c-2.5-2.5-3.5-5.5-3.5-9S9.5 5.5 12 3Z"></path>' +
										'</svg>' +
									'</span>' +
									'<span class="se-booking-location-detail-text">' +
										api.escapeHtml(country) +
									'</span>' +
								'</div>'
							: '') +

						'</div>' +

					'</button>';
			}).join('');

			Array.prototype.forEach.call(
				wrap.querySelectorAll('[data-location-id]'),
				function (button) {
					button.addEventListener('click', function () {
						chooseLocation(button.getAttribute('data-location-id'));
					});
				}
			);
		}

        // Services of the chosen location only (all services until one is chosen).
        api.addServiceFilter(function (service, state) {
            if (!state.locationId) {
                return true;
            }
            var locationId = Number(service.location_id || 0);
            return locationId > 0 && locationId === Number(state.locationId);
        }, s('noServices', 'No services match the selected location.'));

        var continueButton = api.$('#se_booking_to_services');
        if (continueButton) {
            continueButton.addEventListener('click', function () {
                if (!api.state.locationId) {
                    api.setError(s('locationRequired', 'Please select a location to continue.'));
                    return;
                }
                api.goToStep(2);
            });
        }

        api.setLocation(null);
        renderLocations();
        updateLocationContinueButton();
    });
})();
