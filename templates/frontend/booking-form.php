<?php
/**
 * Frontend booking form template.
 *
 * @var array<string,mixed>            $branding
 * @var array<int,array<string,mixed>> $services
 *
 * @package SEBookingPro
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


$se_booking_has_services   = ! empty( $services );
$se_booking_render_context = array( 'surface' => 'booking_form' );
?>
<div
    class="se-booking-app"
    data-layout="<?php echo esc_attr( (string) $branding['layout_style'] ); ?>"
    data-button-style="<?php echo esc_attr( (string) $branding['button_style'] ); ?>"
>

    <div class="se-booking-steps" aria-label="<?php esc_attr_e( 'Booking steps', 'se-booking' ); ?>">
        <?php do_action( 'se_booking_pro_frontend_booking_form_step_labels', $se_booking_render_context ); ?>
        <span class="se-booking-step" data-step="2" data-label="<?php esc_attr_e( 'Service', 'se-booking' ); ?>"><?php esc_html_e( 'Service', 'se-booking' ); ?></span>
        <span class="se-booking-step" data-step="3" data-label="<?php esc_attr_e( 'Staff', 'se-booking' ); ?>"><?php esc_html_e( 'Staff', 'se-booking' ); ?></span>
        <span class="se-booking-step" data-step="4" data-label="<?php esc_attr_e( 'Date', 'se-booking' ); ?>"><?php esc_html_e( 'Date', 'se-booking' ); ?></span>
        <span class="se-booking-step" data-step="5" data-label="<?php esc_attr_e( 'Slot', 'se-booking' ); ?>"><?php esc_html_e( 'Slot', 'se-booking' ); ?></span>
        <span class="se-booking-step" data-step="6" data-label="<?php esc_attr_e( 'Customer', 'se-booking' ); ?>"><?php esc_html_e( 'Customer', 'se-booking' ); ?></span>
        <?php do_action( 'se_booking_pro_frontend_booking_form_step_labels_before_confirm', $se_booking_render_context ); ?>
        <span class="se-booking-step" data-step="8" id="se_booking_step_8" data-label="<?php esc_attr_e( 'Confirm', 'se-booking' ); ?>"><?php esc_html_e( 'Confirm', 'se-booking' ); ?></span>
    </div>

    <div class="se-booking-shell">
        <div class="se-booking-main">
            <?php if ( ! $se_booking_has_services ) : ?>
                <div class="se-booking-empty-state">
                    <strong><?php esc_html_e( 'No services are configured yet.', 'se-booking' ); ?></strong>
                    <p><?php esc_html_e( 'Ask your site administrator to add at least one service before publishing the booking page.', 'se-booking' ); ?></p>
                </div>
            <?php endif; ?>

            <?php do_action( 'se_booking_pro_frontend_booking_form_before_service', $se_booking_render_context ); ?>

            <section class="se-booking-stage" data-panel="2" hidden>
                <div class="se-booking-panel-head">
                    <h3><?php esc_html_e( 'Select Service', 'se-booking' ); ?></h3>
                    <p><?php esc_html_e( 'Pick the service, appointment, or session type you want to book.', 'se-booking' ); ?></p>
                </div>
                <div id="se_booking_services" class="se-booking-card-grid se-booking-service-grid"></div>
                <div class="se-booking-nav">
                    <button type="button" class="se-booking-btn" id="se_booking_service_back" data-back="1" hidden><?php esc_html_e( 'Back', 'se-booking' ); ?></button>
                    <button type="button" class="se-booking-btn se-booking-btn-primary" id="se_booking_to_staff" <?php disabled( ! $se_booking_has_services ); ?>><?php esc_html_e( 'Continue to Staff', 'se-booking' ); ?></button>
                </div>
            </section>

            <section class="se-booking-stage" data-panel="3" hidden>
                <div class="se-booking-panel-head">
                    <h3><?php esc_html_e( 'Select Staff', 'se-booking' ); ?></h3>
                    <p><?php esc_html_e( 'Choose a staff member or continue with any available staff.', 'se-booking' ); ?></p>
                </div>
                <div id="se_booking_staff" class="se-booking-card-grid"></div>
                <div class="se-booking-nav">
                    <button type="button" class="se-booking-btn" data-back="2"><?php esc_html_e( 'Back', 'se-booking' ); ?></button>
                    <button type="button" class="se-booking-btn se-booking-btn-primary" id="se_booking_to_date"><?php esc_html_e( 'Continue to Date', 'se-booking' ); ?></button>
                </div>
            </section>

            <section class="se-booking-stage" data-panel="4" hidden>
                <div class="se-booking-panel-head">
                    <h3><?php esc_html_e( 'Select Date', 'se-booking' ); ?></h3>
                    <p><?php esc_html_e( 'Choose a day to load live slot availability.', 'se-booking' ); ?></p>
                </div>
                <div class="se-booking-date-panel">
                    <label class="se-booking-field" for="se_booking_date_picker"><?php esc_html_e( 'Booking Date', 'se-booking' ); ?></label>
                    <input type="date" id="se_booking_date_picker" class="se-booking-date-input" />
                    <label class="se-booking-flexible-date-toggle" for="se_booking_flexible_date">
                        <input type="checkbox" id="se_booking_flexible_date" value="1" />
                        <span><?php esc_html_e( 'Flexible with date', 'se-booking' ); ?></span>
                    </label>
                </div>
                <div class="se-booking-nav">
                    <button type="button" class="se-booking-btn" data-back="3"><?php esc_html_e( 'Back', 'se-booking' ); ?></button>
                    <button type="button" class="se-booking-btn se-booking-btn-primary" id="se_booking_load_slots"><?php esc_html_e( 'Show Available Times', 'se-booking' ); ?></button>
                </div>
            </section>

            <section class="se-booking-stage" data-panel="5" hidden>
                <div class="se-booking-panel-head">
                    <h3><?php esc_html_e( 'Select Time Slot', 'se-booking' ); ?></h3>
                    <p><?php esc_html_e( 'Choose one of the available time slots for your selected date.', 'se-booking' ); ?></p>
                </div>
                <div class="se-booking-date-panel se-booking-slot-date-panel">
                    <label class="se-booking-field" for="se_booking_slot_date_picker"><?php esc_html_e( 'Booking Date', 'se-booking' ); ?></label>
                    <input type="date" id="se_booking_slot_date_picker" class="se-booking-date-input" />
                </div>
                <div id="se_booking_slots" class="se-booking-slot-grid"></div>
                <div class="se-booking-nav">
                    <button type="button" class="se-booking-btn" data-back="4"><?php esc_html_e( 'Back', 'se-booking' ); ?></button>
                    <button type="button" class="se-booking-btn se-booking-btn-primary" id="se_booking_to_customer"><?php esc_html_e( 'Continue to Customer Details', 'se-booking' ); ?></button>
                </div>
            </section>

            <section class="se-booking-stage" data-panel="6" hidden>
                <div class="se-booking-panel-head">
                    <h3><?php esc_html_e( 'Customer Details', 'se-booking' ); ?></h3>
                    <p><?php esc_html_e( 'Enter the primary booking contact details.', 'se-booking' ); ?></p>
                </div>
                <div class="se-booking-form-grid">
                    <label class="se-booking-field" for="se_booking_customer_name"><?php esc_html_e( 'Full Name', 'se-booking' ); ?></label>
                    <input type="text" id="se_booking_customer_name" autocomplete="name" />
                    <label class="se-booking-field" for="se_booking_customer_email"><?php esc_html_e( 'Email Address', 'se-booking' ); ?></label>
                    <input type="email" id="se_booking_customer_email" autocomplete="email" />
                    <label class="se-booking-field" for="se_booking_customer_phone"><?php esc_html_e( 'Phone Number', 'se-booking' ); ?></label>
                    <input type="text" id="se_booking_customer_phone" autocomplete="tel" required />
                    <label class="se-booking-field" for="se_booking_customer_notes"><?php esc_html_e( 'Notes', 'se-booking' ); ?></label>
                    <textarea id="se_booking_customer_notes" rows="4"></textarea>
                </div>
                <div class="se-booking-nav">
                    <button type="button" class="se-booking-btn" data-back="5"><?php esc_html_e( 'Back', 'se-booking' ); ?></button>
                    <button type="button" class="se-booking-btn se-booking-btn-primary" id="se_booking_customer_continue"><?php esc_html_e( 'Continue', 'se-booking' ); ?></button>
                </div>
            </section>

            <?php do_action( 'se_booking_pro_frontend_booking_form_before_confirm', $se_booking_render_context ); ?>

            <section class="se-booking-stage" data-panel="8" hidden>
                <div class="se-booking-panel-head">
                    <h3><?php esc_html_e( 'Confirm Booking', 'se-booking' ); ?></h3>
                    <p><?php esc_html_e( 'Review the booking details and continue to secure the reservation.', 'se-booking' ); ?></p>
                </div>
                <div id="se_booking_confirm_summary" class="se-booking-confirm-grid"></div>
                <div id="se_booking_quote_note" class="se-booking-inline-note" hidden></div>
                <div id="se_booking_payment_methods" class="se-booking-payment-methods" hidden>
                    <h4><?php esc_html_e( 'Payment Method', 'se-booking' ); ?></h4>
                    <div id="se_booking_payment_method_grid" class="se-booking-payment-method-grid"></div>
                    <p id="se_booking_payment_method_note" class="se-booking-inline-note"></p>
                </div>
                <div id="se_booking_payment_box" class="se-booking-payment-box" hidden>
                    <h4><?php esc_html_e( 'Complete Payment', 'se-booking' ); ?></h4>
                    <p><?php esc_html_e( 'Your slot is locked while you complete payment.', 'se-booking' ); ?></p>
                    <div class="se-booking-payment-meta">
                        <p><strong><?php esc_html_e( 'Booking Number', 'se-booking' ); ?>:</strong> <span id="se_booking_booking_number">-</span></p>
                        <p><strong><?php esc_html_e( 'Amount', 'se-booking' ); ?>:</strong> <span id="se_booking_booking_amount">-</span></p>
                        <p><strong><?php esc_html_e( 'Lock Expires (local time)', 'se-booking' ); ?>:</strong> <span id="se_booking_lock_expiry">-</span></p>
                    </div>
                    <div id="se_booking_payment_buttons" class="se-booking-payment-buttons"></div>
                </div>
                <?php do_action( 'se_booking_pro_frontend_booking_form_after_confirm', $se_booking_render_context ); ?>
                <div class="se-booking-nav">
                    <button type="button" class="se-booking-btn" id="se_booking_confirm_back" data-back="6"><?php esc_html_e( 'Back', 'se-booking' ); ?></button>
                    <button type="button" class="se-booking-btn se-booking-btn-primary" id="se_booking_submit_booking"><?php esc_html_e( 'Continue', 'se-booking' ); ?></button>
                </div>
            </section>

            <section class="se-booking-stage" data-panel="success" hidden>
                <div class="se-booking-success-head">
                    <h3><?php esc_html_e( 'Booking Created', 'se-booking' ); ?></h3>
                    <p id="se_booking_success_message"><?php esc_html_e( 'Your booking has been created successfully.', 'se-booking' ); ?></p>
                </div>
                <div class="se-booking-confirm-grid">
                    <div class="se-booking-confirm-item"><span><?php esc_html_e( 'Booking Number', 'se-booking' ); ?></span><strong id="se_booking_success_booking_number">-</strong></div>
                    <div class="se-booking-confirm-item"><span><?php esc_html_e( 'Status', 'se-booking' ); ?></span><strong id="se_booking_success_status">-</strong></div>
                    <div class="se-booking-confirm-item"><span><?php esc_html_e( 'Location', 'se-booking' ); ?></span><strong id="se_booking_success_location">-</strong></div>
                    <div class="se-booking-confirm-item"><span><?php esc_html_e( 'Service', 'se-booking' ); ?></span><strong id="se_booking_success_service">-</strong></div>
                    <div class="se-booking-confirm-item"><span><?php esc_html_e( 'Staff', 'se-booking' ); ?></span><strong id="se_booking_success_staff">-</strong></div>
                    <div class="se-booking-confirm-item"><span><?php esc_html_e( 'Date', 'se-booking' ); ?></span><strong id="se_booking_success_date">-</strong></div>
                    <div class="se-booking-confirm-item"><span><?php esc_html_e( 'Time', 'se-booking' ); ?></span><strong id="se_booking_success_time">-</strong></div>
                    <div class="se-booking-confirm-item"><span><?php esc_html_e( 'Timezone', 'se-booking' ); ?></span><strong id="se_booking_success_timezone">-</strong></div>
                    <div class="se-booking-confirm-item"><span><?php esc_html_e( 'Total', 'se-booking' ); ?></span><strong id="se_booking_success_total">-</strong></div>
                </div>
                <div class="se-booking-nav">
                    <button type="button" class="se-booking-btn se-booking-btn-primary" id="se_booking_restart"><?php esc_html_e( 'Book Another Slot', 'se-booking' ); ?></button>
                </div>
            </section>
			
			<div class="se-booking-loading" hidden><?php esc_html_e( 'Loading...', 'se-booking' ); ?></div>
			<div class="se-booking-error" hidden></div>
        </div>

        <aside class="se-booking-side">
            <section class="se-booking-summary-card">
                <h3><?php esc_html_e( 'Booking Summary', 'se-booking' ); ?></h3>
                <dl class="se-booking-summary-list">
                    <div><dt><?php esc_html_e( 'Location', 'se-booking' ); ?></dt><dd id="se_booking_summary_location">-</dd></div>
                    <div><dt><?php esc_html_e( 'Service', 'se-booking' ); ?></dt><dd id="se_booking_summary_service">-</dd></div>
                    <div><dt><?php esc_html_e( 'Staff', 'se-booking' ); ?></dt><dd id="se_booking_summary_staff">-</dd></div>
                    <div><dt><?php esc_html_e( 'Date', 'se-booking' ); ?></dt><dd id="se_booking_summary_date">-</dd></div>
                    <div><dt><?php esc_html_e( 'Time', 'se-booking' ); ?></dt><dd id="se_booking_summary_time">-</dd></div>
                    <div><dt><?php esc_html_e( 'Timezone', 'se-booking' ); ?></dt><dd id="se_booking_summary_timezone">-</dd></div>
                    <?php do_action( 'se_booking_pro_frontend_booking_form_summary_rows', $se_booking_render_context ); ?>
                    <div><dt><?php esc_html_e( 'Total', 'se-booking' ); ?></dt><dd id="se_booking_summary_total">-</dd></div>
                </dl>
            </section>
            <section class="se-booking-summary-card se-booking-summary-card-muted">
                <h3><?php esc_html_e( 'How it Works', 'se-booking' ); ?></h3>
                <ol class="se-booking-guide-list">
                    <li><?php esc_html_e( 'Pick the service that fits your booking.', 'se-booking' ); ?></li>
                    <li><?php esc_html_e( 'Select staff, date, and an available time slot.', 'se-booking' ); ?></li>
                    <li><?php esc_html_e( 'Enter booking details and confirm securely.', 'se-booking' ); ?></li>
                </ol>
            </section>
        </aside>
    </div>

    <noscript>
        <div class="se-booking-empty-state">
            <strong><?php esc_html_e( 'JavaScript is required to complete the booking wizard.', 'se-booking' ); ?></strong>
            <p><?php esc_html_e( 'Please enable JavaScript in your browser and reload the page.', 'se-booking' ); ?></p>
        </div>
    </noscript>
</div>
