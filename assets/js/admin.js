(function () {
	'use strict';

	if (typeof jQuery === 'undefined') {
		return;
	}

	jQuery(function ($) {
		var admin = window.seBookingAdmin || {};
		var restUrl = String(admin.restUrl || '').replace(/\/$/, '');
		var restNonce = String(admin.nonce || '');
		var today = String(admin.today || '');
		var currency = String(admin.currency || 'USD');
		var strings = admin.strings || {};

		function t(key, fallback) {
			return strings[key] ? String(strings[key]) : String(fallback || '');
		}

		function formatStatusLabel(status) {
			var statusKey = String(status || '').toLowerCase();
			var statusLabels = {
				pending: t('statusPending', 'Pending'),
				confirmed: t('statusConfirmed', 'Confirmed'),
				checked_in: t('statusCheckedIn', 'Checked in'),
				in_progress: t('statusInProgress', 'In progress'),
				completed: t('statusCompleted', 'Completed'),
				cancelled: t('statusCancelled', 'Cancelled'),
				expired: t('statusExpired', 'Expired'),
			};

			return statusLabels[statusKey] || statusKey.replace(/_/g, ' ');
		}


		function applyRuntimeStyles() {
			$('[data-se-booking-height]').each(function () {
				var $node = $(this);
				var height = parseInt($node.attr('data-se-booking-height'), 10);
				if (!Number.isFinite(height)) {
					height = 4;
				}
				height = Math.max(4, Math.min(100, height));
				$node.css('height', height + '%');
			});

			$('[data-se-booking-width]').each(function () {
				var $node = $(this);
				var width = parseInt($node.attr('data-se-booking-width'), 10);
				if (!Number.isFinite(width)) {
					width = 0;
				}
				width = Math.max(0, Math.min(100, width));
				$node.css('width', width + '%');
			});
		}

		function escHtml(value) {
			return String(value || '')
				.replace(/&/g, '&amp;')
				.replace(/</g, '&lt;')
				.replace(/>/g, '&gt;')
				.replace(/"/g, '&quot;')
				.replace(/'/g, '&#39;');
		}

		function fallbackCopy(text) {
			var temp = $('<textarea aria-hidden="true"></textarea>');
			temp.css({ position: 'fixed', top: '-9999px', left: '-9999px', opacity: 0 });
			temp.val(text);
			$('body').append(temp);
			temp.trigger('focus');
			temp.trigger('select');
			try {
				document.execCommand('copy');
			} catch (e) {
				return false;
			} finally {
				temp.remove();
			}
			return true;
		}

		function withQuery(path, params) {
			var query = new URLSearchParams();
			Object.keys(params || {}).forEach(function (key) {
				var value = params[key];
				if (value === undefined || value === null || value === '') {
					return;
				}
				query.append(key, String(value));
			});

			var url = restUrl + path;
			var encoded = query.toString();
			if (encoded) {
				url += (url.indexOf('?') >= 0 ? '&' : '?') + encoded;
			}
			return url;
		}

		function api(path, method, payload) {
			var httpMethod = String(method || 'GET').toUpperCase();
			var headers = {
				'Content-Type': 'application/json',
				'X-WP-Nonce': restNonce,
			};

			var options = {
				method: httpMethod,
				credentials: 'same-origin',
				headers: headers,
			};

			var url = restUrl + path;
			if ('GET' === httpMethod) {
				url = withQuery(path, payload || {});
			} else if (payload) {
				options.body = JSON.stringify(payload);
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
						var msg = (json && json.error && json.error.message) || json.message || t('error', 'Unable to load data.');
						throw new Error(msg);
					}
					return json;
				});
			});
		}

		function payloadData(payload) {
			if (payload && typeof payload === 'object' && payload.data && payload.success !== undefined) {
				return payload.data;
			}
			return payload || {};
		}

		function arrayFrom(payload, key) {
			var data = payloadData(payload);
			if (Array.isArray(data[key])) {
				return data[key];
			}
			if (Array.isArray(payload && payload[key])) {
				return payload[key];
			}
			return [];
		}

		function formatTimeRange(startTime, endTime) {
			var start = String(startTime || '').slice(0, 5);
			var end = String(endTime || '').slice(0, 5);
			return (start || '--:--') + ' - ' + (end || '--:--');
		}

		function adminPageUrl(page, params) {
			var query = new URLSearchParams();
			query.append('page', String(page || ''));
			Object.keys(params || {}).forEach(function (key) {
				var value = params[key];
				if (value === undefined || value === null || value === '') {
					return;
				}
				query.append(key, String(value));
			});
			return window.location.pathname + '?' + query.toString();
		}

		function setKpi(name, value) {
			$('[data-kpi="' + name + '"]').text(String(value));
		}

		function renderRows($tbody, rows, cols, renderer) {
			if (!$tbody.length) {
				return;
			}
			if (!Array.isArray(rows) || !rows.length) {
				$tbody.html('<tr><td colspan="' + cols + '">' + escHtml(t('emptyRows', 'No records found.')) + '</td></tr>');
				return;
			}
			var html = rows.map(renderer).join('');
			$tbody.html(html);
		}

		function renderPagination($container, pagination, onPage) {
			if (!$container || !$container.length) {
				return;
			}
			$container.empty();
			var page = parseInt(pagination && pagination.page, 10) || 1;
			var totalPages = parseInt(pagination && pagination.total_pages, 10) || 0;
			if (totalPages <= 1) {
				return;
			}

			var $previous = $('<button type="button" class="button button-secondary">').text('Previous');
			var $next = $('<button type="button" class="button button-secondary">').text('Next');
			var $label = $('<span class="se-booking-pagination-label">').text('Page ' + page + ' of ' + totalPages);
			$previous.prop('disabled', page <= 1);
			$next.prop('disabled', page >= totalPages);
			$previous.on('click', function () {
				if (page > 1) {
					onPage(page - 1);
				}
			});
			$next.on('click', function () {
				if (page < totalPages) {
					onPage(page + 1);
				}
			});
			$container.append($previous, $label, $next);
		}

		function renderBadge(status) {
			var statusKey = String(status || '').toLowerCase().replace(/[^a-z_]/g, '');
			return '<span class="se-booking-badge">' + escHtml(formatStatusLabel(status)) + '</span>';
		}

		$('.se-booking-copy-shortcode').on('click', function () {
			var button = $(this);
			var value = String(button.data('copy') || '');
			if (!value) {
				return;
			}
			var copiedLabel = String(button.data('copied-label') || 'Copied');
			var initialLabel = button.text();
			var markCopied = function () {
				button.addClass('is-copied').text(copiedLabel);
				window.setTimeout(function () {
					button.removeClass('is-copied').text(initialLabel);
				}, 1200);
			};

			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(value).then(markCopied).catch(function () {
					if (fallbackCopy(value)) {
						markCopied();
					}
				});
				return;
			}
			if (fallbackCopy(value)) {
				markCopied();
			}
		});

		if ($.fn.wpColorPicker) {
			$('.se-booking-color-field').wpColorPicker();
		}

		function bootDashboard() {
			var $app = $('#se-booking-dashboard-app');
			if (!$app.length) {
				return;
			}

			var $todayBody = $('#se-booking-dashboard-today-body');

			api('/services', 'GET')
				.then(function (servicesPayload) {
					var services = arrayFrom(servicesPayload, 'services');
					setKpi('services_count', services.length);
					return api('/staff', 'GET');
				})
				.then(function (staffPayload) {
					var staff = arrayFrom(staffPayload, 'staff');
					setKpi('staff_count', staff.length);
					return api('/today-bookings', 'GET', { date: today });
				})
				.then(function (bookingsPayload) {
					var data = payloadData(bookingsPayload);
					var bookings = Array.isArray(data.bookings) ? data.bookings : [];
					var confirmed = 0;
					var checkedIn = 0;
					var pending = 0;
					var revenue = 0;
					var statusCounts = {};

					bookings.forEach(function (row) {
						var status = String(row.lifecycle_status || row.status || 'pending');
						statusCounts[status] = (statusCounts[status] || 0) + 1;
						if ('confirmed' === status) {
							confirmed += 1;
							revenue += Number(row.total || 0);
						}
						if ('checked_in' === status || 'in_progress' === status || 'completed' === status) {
							checkedIn += 1;
						}
						if ('pending' === status) {
							pending += 1;
						}
					});

					setKpi('confirmed_today', confirmed);
					setKpi('checked_in_today', checkedIn);
					setKpi('pending_count', pending);
					setKpi('revenue_today', revenue.toFixed(2) + ' ' + currency);

					renderRows($todayBody, bookings, 5, function (row) {
						return (
							'<tr>' +
							'<td>' + escHtml(row.booking_number || '') + '</td>' +
							'<td>' + escHtml(row.service_name || '') + (row.location_name ? '<br><small>' + escHtml(row.location_name) + '</small>' : '') + '</td>' +
							'<td>' + escHtml(row.customer_name || '') + '</td>' +
							'<td>' + escHtml(formatTimeRange(row.start_time, row.end_time) + ' (' + (row.timezone_label || '') + ')') + '</td>' +
							'<td>' + renderBadge(row.lifecycle_status || row.status || '') + '</td>' +
							'</tr>'
						);
					});

					applyRuntimeStyles();
					return { statusCounts: statusCounts };
				})
				.catch(function () {
					$todayBody.html('<tr><td colspan="5">' + escHtml(t('error', 'Unable to load data.')) + '</td></tr>');
				});
		}

		function loadStaffSelect($select) {
			return api('/staff', 'GET').then(function (payload) {
				var staff = arrayFrom(payload, 'staff');
				var options = ['<option value="0">' + escHtml(t('allStaff', 'All Staff')) + '</option>'];
				staff.forEach(function (row) {
					options.push('<option value="' + escHtml(row.id) + '">' + escHtml(row.name || '') + '</option>');
				});
				$select.html(options.join(''));
			});
		}
		function formatTextValue(value) {			var text = String(value || '-').replace(/_/g, ' ');			return text.charAt(0).toUpperCase() + text.slice(1);		}
		function formatPaymentValue(value) {
			var normalized = String(value || '').toLowerCase();
			return ['not_required', 'no_payment_required'].indexOf(normalized) !== -1 ? 'Not required' : formatTextValue(value);
		}
		function bookingActions(row) {
			var status = String(row.lifecycle_status || row.status || '').toLowerCase();
			var payment = String(row.payment_status || '').toLowerCase();
			var payload = 'data-booking-uid="' + escHtml(row.booking_uid || '') + '" data-verification-token="' + escHtml(row.verification_token || '') + '" data-booking-id="' + escHtml(row.id || '') + '"';
			var buttons = [];
			if ('confirmed' === status && row.booking_uid && row.verification_token) buttons.push('<button type="button" class="button button-small se-booking-action" data-action="checkin" ' + payload + '>Check In</button>');
			if ('checked_in' === status && row.booking_uid && row.verification_token) buttons.push('<button type="button" class="button button-small se-booking-action" data-action="complete" ' + payload + '>Check Out</button>');
			if (['pending', 'confirmed'].indexOf(status) !== -1 && row.booking_uid && row.verification_token) buttons.push('<button type="button" class="button button-small se-booking-action" data-action="cancel" ' + payload + '>Cancel</button>');
			if (false !== row.payment_actions_allowed && ['pending', 'failed'].indexOf(payment) !== -1 && row.id) buttons.push('<button type="button" class="button button-small se-booking-action" data-action="mark-paid" ' + payload + '>Mark Paid</button>');
			if (false !== row.payment_actions_allowed && 'pending' === payment && row.booking_uid && row.verification_token) buttons.push('<button type="button" class="button button-small se-booking-action" data-action="mark-failed" ' + payload + '>Mark Failed</button>');
			return buttons.length ? buttons.join(' ') : '-';
		}
		function loadBookingsTable($tbody, dateValue, staffValue, cols, page, onPageLoaded) {
			renderRows($tbody, [], cols, function () { return ''; });
			var $pagination = $('#se-booking-bookings-pagination');
			page = Math.max(1, parseInt(page, 10) || 1);
			var $dayFilter = $('#se_booking_bookings_day_filter');
			var $month = $('#se_booking_bookings_month');
			var monthValue = String($month.val() || dateValue.slice(0, 7));
			var dateFrom = dateValue;
			var dateTo = dateValue;
			if ($dayFilter.is(':checked')) {
				dateFrom = dateValue;
				dateTo = dateValue;
			} else {
				var monthParts = monthValue.split('-');
				var year = Number(monthParts[0]);
				var month = Number(monthParts[1]);
				var daysInMonth = new Date(year, month, 0).getDate();
				dateFrom = monthValue + '-01';
				dateTo = monthValue + '-' + String(daysInMonth).padStart(2, '0');
			}
			return api('/today-bookings', 'GET', { date_from: dateFrom, date_to: dateTo, staff_id: staffValue, page: page, per_page: 20 }).then(function (payload) {
				var data = payloadData(payload);
				var rows = Array.isArray(data.bookings) ? data.bookings : [];
				renderRows($tbody, rows, cols, function (row) {
					var status = String(row.lifecycle_status || row.status || '');
					var hasCheckinStatus = row.checkin_status !== undefined && row.checkin_status !== null && row.checkin_status !== '';
					var checkinStatus = Number(row.checkin_status);
					var isCheckedIn = hasCheckinStatus ? checkinStatus === 1 : ['checked_in', 'in_progress', 'completed'].indexOf(status) !== -1;
					var checkin = isCheckedIn ? 'Checked In' : 'Not Checked In';
					var details = '<details><summary>View details</summary><p><strong>Customer:</strong> ' + escHtml((row.customer_name || '') + (row.customer_email ? ' (' + row.customer_email + ')' : '')) + '<br><strong>Location:</strong> ' + escHtml(row.location_name || '-') + '<br><strong>Booking Time:</strong> ' + escHtml((row.booking_date || '') + ' ' + String(row.start_time || '').slice(0, 5) + ' - ' + String(row.end_time || '').slice(0, 5) + ' (' + (row.timezone_label || '') + ')') + '<br><strong>Amount:</strong> ' + escHtml(Number(row.total || 0).toFixed(2) + ' ' + (row.currency || currency)) + '<br><strong>Payment:</strong> ' + escHtml(formatPaymentValue(row.payment_status) + ' / ' + formatPaymentValue(row.payment_method)) + '<br><strong>Check-In:</strong> ' + escHtml(checkin) + '</p>' + bookingActions(row) + '</details>';
					return '<tr><td>' + escHtml(row.booking_number || '') + '</td><td>' + escHtml(row.service_name || '') + '</td><td>' + escHtml(row.location_name || '-') + '</td><td>' + escHtml(row.resource_label || row.staff_name || '') + '</td><td>' + escHtml((row.booking_date || '') + ' ' + String(row.start_time || '').slice(0, 5) + ' - ' + String(row.end_time || '').slice(0, 5) + ' (' + (row.timezone_label || '') + ')') + '</td><td>' + renderBadge(status) + '</td><td class="se-booking-actions">' + details + '</td></tr>';
				});
				var pagination = data.pagination || { page: page, total_pages: 0 };
				if (onPageLoaded) {
					onPageLoaded(parseInt(pagination.page, 10) || page);
				}
				renderPagination($pagination, pagination, function (nextPage) {
					loadBookingsTable($tbody, dateValue, staffValue, cols, nextPage, onPageLoaded);
				});
			});
		}

		function bootBookings() {
			var $app = $('#se-booking-bookings-app');
			if (!$app.length) {
				return;
			}
			var $filter = $('#se-booking-bookings-filter');
			var $date = $('#se_booking_bookings_date');
			var $staff = $('#se_booking_bookings_staff');
			var $tbody = $('#se-booking-bookings-body');
			var currentPage = 1;
			function reloadBookings(page) {
				return loadBookingsTable($tbody, $date.val(), $staff.val(), 7, page, function (loadedPage) {
					currentPage = loadedPage;
				});
			}

			loadStaffSelect($staff).catch(function () { return null; });

			$filter.on('submit', function (e) {
				e.preventDefault();
				currentPage = 1;
				reloadBookings(1).catch(function () {
					$tbody.html('<tr><td colspan="7">' + escHtml(t('error', 'Unable to load data.')) + '</td></tr>');
				});
			});
			$tbody.on('click', '.se-booking-action', function () {
				var $button = $(this), action = String($button.data('action') || ''), endpoint = { checkin: '/checkin', complete: '/complete', cancel: '/cancel', 'mark-paid': '/payment/mark-paid', 'mark-failed': '/payment/mark-failed' }[action];
				if (!endpoint) return;
				var payload = { booking_uid: String($button.data('booking-uid') || ''), verification_token: String($button.data('verification-token') || ''), payment_method: 'pay_at_location' };
				if ('mark-paid' === action || 'mark-failed' === action) payload.booking_id = Number($button.data('booking-id') || 0);
				$button.prop('disabled', true);
				api(endpoint, 'POST', payload).then(function () { return reloadBookings(currentPage); }).catch(function (error) { window.alert(error.message || t('error', 'Unable to load data.')); }).finally(function () { $button.prop('disabled', false); });
			});
			reloadBookings(1).catch(function () {});
		}

		function renderCustomerRows($tbody, rows) {
			renderRows($tbody, rows, 6, function (row) {
				var viewUrl = adminPageUrl('se-booking-pro-customers', { customer_id: row.id || 0 });
				return (
					'<tr>' +
					'<td>' + escHtml(row.name || '') + '</td>' +
					'<td>' + escHtml(row.email || '') + '</td>' +
					'<td>' + escHtml(row.phone || '') + '</td>' +
					'<td>' + escHtml(row.total_bookings || 0) + '</td>' +
					'<td>' + escHtml(row.last_booking_at_utc || '') + '</td>' +
					'<td><a href="' + escHtml(viewUrl) + '">' + escHtml(t('viewDetail', 'View Detail')) + '</a></td>' +
					'</tr>'
				);
			});
		}

		function bootCustomers() {
			var $app = $('#se-booking-customers-app');
			if (!$app.length) {
				return;
			}

			var $form = $('#se-booking-customers-filter');
			var $q = $('#se_booking_customers_q');
			var $from = $('#se_booking_customers_from');
			var $to = $('#se_booking_customers_to');
			var $tbody = $('#se-booking-customers-body');
			var $pagination = $('#se-booking-customers-pagination');
			var currentPage = 1;

			function loadCustomers(page) {
				page = Math.max(1, parseInt(page, 10) || 1);
				return api('/customers', 'GET', {
					q: $q.val(),
					date_from: $from.val(),
					date_to: $to.val(),
					page: page,
					per_page: 20,
				}).then(function (payload) {
					var rows = arrayFrom(payload, 'customers');
					renderCustomerRows($tbody, rows);
					var data = payloadData(payload);
					var pagination = data.pagination || { page: page, total_pages: 0 };
					currentPage = parseInt(pagination.page, 10) || page;
					renderPagination($pagination, pagination, loadCustomers);
				});
			}

			$form.on('submit', function (e) {
				e.preventDefault();
				currentPage = 1;
				loadCustomers(1).catch(function () {
					$tbody.html('<tr><td colspan="6">' + escHtml(t('error', 'Unable to load data.')) + '</td></tr>');
				});
			});

			loadCustomers(1).catch(function () {
				return null;
			});
		}

		function bootSimpleTable(appId, endpoint, key, bodyId, cols, renderer) {
			var $app = $(appId);
			if (!$app.length) {
				return;
			}
			var $tbody = $(bodyId);
			api(endpoint, 'GET')
				.then(function (payload) {
					var rows = arrayFrom(payload, key);
					renderRows($tbody, rows, cols, renderer);
				})
				.catch(function () {
					$tbody.html('<tr><td colspan="' + cols + '">' + escHtml(t('error', 'Unable to load data.')) + '</td></tr>');
				});
		}

		$(document).off('click.se-bookingConfirm', 'a[data-se-booking-confirm]').on('click.se-bookingConfirm', 'a[data-se-booking-confirm]', function (e) {
			var message = String($(this).attr('data-se-booking-confirm') || '');
			if (message && !window.confirm(message)) {
				e.preventDefault();
			}
		});

		/*
		 * Generic helpers for extension admin screens (SE Booking Pro, add-ons).
		 * Available from a jQuery ready callback in any script that depends on
		 * the 'se-booking-pro-admin' handle. See docs/addons/ADDON-EXTENSION-GUIDE.md.
		 */
		window.seBookingAdminApi = {
			api: api,
			withQuery: withQuery,
			payloadData: payloadData,
			arrayFrom: arrayFrom,
			escHtml: escHtml,
			t: t,
			formatStatusLabel: formatStatusLabel,
			formatTimeRange: formatTimeRange,
			renderRows: renderRows,
			renderBadge: renderBadge,
			applyRuntimeStyles: applyRuntimeStyles,
			today: today,
			currency: currency,
		};

		applyRuntimeStyles();
		bootDashboard();
		bootBookings();
		bootCustomers();

		/* bootSimpleTable('#se-booking-staff-app', '/staff', 'staff', '#se-booking-staff-body', 6, function (row) {
			var editUrl = adminPageUrl('se-booking-pro-staff', { staff_id: row.id || 0 });
			var servicesLabel = row.services ? t('configured', 'Configured') : t('allUnassigned', 'All / Unassigned');
			return (
				'<tr>' +
				'<td>' + escHtml(row.name || '') + '</td>' +
				'<td>' + escHtml(row.email || '') + '</td>' +
				'<td>' + escHtml(row.phone || '') + '</td>' +
				'<td>' + escHtml(row.role || '') + '</td>' +
				'<td>' + escHtml(servicesLabel) + '</td>' +
				'<td><a href="' + escHtml(editUrl) + '">' + escHtml(t('edit', 'Edit')) + '</a></td>' +
				'</tr>'
			);
		}); */
	});
})();
