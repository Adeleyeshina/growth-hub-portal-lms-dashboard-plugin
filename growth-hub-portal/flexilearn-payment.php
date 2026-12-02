<?php
/**
 * Plugin Name: Growth Hub FlexiLearn Payments
 * Description: Weekly installment payment system for Tutor LMS/WooCommerce courses. Course duration (1-12 months) determines weekly installment count; payments must be exact multiples of the weekly amount; each valid payment unlocks that many weeks of content; a registration fee is bundled into the student's first payment (Pay Full or FlexiLearn). Replaces the earlier flexible 3-tranche system.
 * Version: 2.0.0
 * Author: Shina Adeleye
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * ============================================================
 * 0. STUDENT ROLE — make sure a proper "student" role exists,
 *    and ADD it to users on payment (alongside WooCommerce's
 *    default "customer" role, not replacing it).
 * ============================================================
 */
add_action( 'init', function() {
    if ( ! get_role( 'student' ) ) {
        add_role( 'student', 'Student', array(
            'read' => true,
        ) );
    }
});

function gh_assign_student_role( $user_id ) {
    $user = get_userdata( $user_id );
    if ( $user && ! in_array( 'student', (array) $user->roles, true ) ) {
        $user->add_role( 'student' );
    }
}

/**
 * ============================================================
 * 1. HELPERS — all course-level settings read/write as raw post
 *    meta directly (no ACF dependency, matches what we settled
 *    on after the Tutor-builder/ACF saving problems).
 * ============================================================
 */

function gh_get_course_price( $course_id ) {
    if ( ! function_exists( 'tutor_utils' ) ) {
        return 0;
    }
    $product_id = tutor_utils()->get_course_product_id( $course_id );
    if ( ! $product_id ) {
        return 0;
    }
    $product = wc_get_product( $product_id );
    return $product ? (float) $product->get_price() : 0;
}

// Course duration in months (1-12) -> number of weeks (4 weeks/month, capped at 48)
function gh_get_num_weeks( $course_id ) {
    $months = max( 0, min( 12, (int) get_post_meta( $course_id, 'course_duration_months', true ) ) );
    return $months * 4;
}

// The amount due per week — manual override takes priority, otherwise auto-computed from price/weeks
function gh_get_weekly_amount( $course_id ) {
    $override = (float) get_post_meta( $course_id, 'weekly_amount_override', true );
    if ( $override > 0 ) {
        return $override;
    }
    $num_weeks = gh_get_num_weeks( $course_id );
    if ( $num_weeks <= 0 ) {
        return 0;
    }
    $price = gh_get_course_price( $course_id );
    return $price > 0 ? round( $price / $num_weeks, 2 ) : 0;
}

function gh_get_registration_fee( $course_id ) {
    $fee = get_post_meta( $course_id, 'registration_fee', true );
    return $fee === '' ? 10000 : (float) $fee;
}

function gh_get_weeks_paid( $user_id, $course_id ) {
    return max( 0, (int) get_user_meta( $user_id, '_gh_fl_weeks_paid_' . $course_id, true ) );
}

function gh_is_registration_paid( $user_id, $course_id ) {
    return 'yes' === get_user_meta( $user_id, '_gh_fl_registration_paid_' . $course_id, true );
}

/**
 * Full progress snapshot for a student on a FlexiLearn course.
 */
function gh_fl_get_progress( $user_id, $course_id ) {
    $locked_price  = $user_id ? (float) get_user_meta( $user_id, '_gh_fl_locked_price_' . $course_id, true ) : 0;
    $locked_weekly = $user_id ? (float) get_user_meta( $user_id, '_gh_fl_locked_weekly_amount_' . $course_id, true ) : 0;
    $locked_weeks  = $user_id ? (int) get_user_meta( $user_id, '_gh_fl_locked_num_weeks_' . $course_id, true ) : 0;

    if ( $locked_price > 0 && $locked_weekly > 0 && $locked_weeks > 0 ) {
        // This student has already made at least one payment — honor the rate
        // they locked in then, even if the course's price/settings change later.
        $price         = $locked_price;
        $num_weeks     = $locked_weeks;
        $weekly_amount = $locked_weekly;
    } else {
        // Not started yet (or a guest) — use the course's current live settings.
        $price         = gh_get_course_price( $course_id );
        $num_weeks     = gh_get_num_weeks( $course_id );
        $weekly_amount = gh_get_weekly_amount( $course_id );
    }

    $weeks_paid     = $user_id ? gh_get_weeks_paid( $user_id, $course_id ) : 0;
    $reg_paid       = $user_id ? gh_is_registration_paid( $user_id, $course_id ) : false;
    $amount_paid    = $weeks_paid * $weekly_amount;
    $remaining      = max( 0, $price - $amount_paid );

    return array(
        'price'             => $price,
        'num_weeks'         => $num_weeks,
        'weekly_amount'     => $weekly_amount,
        'registration_fee'  => gh_get_registration_fee( $course_id ),
        'registration_paid' => $reg_paid,
        'weeks_paid'        => $weeks_paid,
        'weeks_remaining'   => max( 0, $num_weeks - $weeks_paid ),
        'amount_paid'       => $amount_paid,
        'remaining'         => $remaining,
        'is_fully_paid'     => $num_weeks > 0 && $weeks_paid >= $num_weeks,
    );
}

function gh_get_payment_page_url( $course_id ) {
    // Send students to the course page, where the payment shortcode now lives.
    $url = get_permalink( $course_id );
    if ( $url ) {
        return $url;
    }

    // Fallback: the course's linked product page.
    if ( function_exists( 'tutor_utils' ) ) {
        $product_id = tutor_utils()->get_course_product_id( $course_id );
        if ( $product_id ) {
            return get_permalink( $product_id );
        }
    }

    return home_url();
}

// Course -> Topic -> content hierarchy (lesson/quiz/assignment)
function gh_get_course_id_from_content( $content_id ) {
    $topic_id = wp_get_post_parent_id( $content_id );
    if ( ! $topic_id ) {
        return 0;
    }
    return wp_get_post_parent_id( $topic_id );
}

/**
 * ============================================================
 * 2. FRONT-END PAYMENT FORM — shortcode [gh_tranche_payment]
 *    (name kept the same so existing Elementor placements still work)
 * ============================================================
 */
add_shortcode( 'gh_tranche_payment', 'gh_render_flexilearn_payment_form' );
function gh_render_flexilearn_payment_form( $atts ) {
    $atts = shortcode_atts( array( 'course_id' => 0 ), $atts );
    $course_id = intval( $atts['course_id'] );

    if ( ! $course_id && function_exists( 'tutor_utils' ) ) {
        if ( is_singular( 'courses' ) ) {
            $course_id = get_the_ID();
        } elseif ( is_singular( 'product' ) ) {
            $course_ref = tutor_utils()->product_belongs_with_course( get_the_ID() );
            if ( $course_ref ) {
                $course_id = $course_ref->post_id;
            }
        }
    }

    if ( ! $course_id || ! function_exists( 'tutor_utils' ) ) {
        return '';
    }

    $num_weeks = gh_get_num_weeks( $course_id );
    if ( $num_weeks < 1 ) {
        return ''; // FlexiLearn not enabled on this course.
    }

    $user_id  = get_current_user_id(); // 0 for guests — handled with sane defaults.
    $progress = gh_fl_get_progress( $user_id, $course_id );

    if ( $progress['is_fully_paid'] ) {
        return '<p>This course is fully paid. Enjoy your course!</p>';
    }

    $registration_due = ! $progress['registration_paid'] && $progress['registration_fee'] > 0;
    $has_paid         = $progress['weeks_paid'] > 0;
    $box_id           = 'gh-fl-' . $course_id;
    $symbol           = html_entity_decode( get_woocommerce_currency_symbol() );

    // Post the forms to the course's linked product page. Its cart cookies survive for
    // guests, while the course page's response was losing them.
    $linked_product_id = tutor_utils()->get_course_product_id( $course_id );
    $form_action       = $linked_product_id ? get_permalink( $linked_product_id ) : '';
    if ( ! $form_action ) {
        $form_action = wc_get_cart_url();
    }

    ob_start();
    ?>
    <div class="gh-tranche-payment-box" style="max-width:520px;">
        <style>
            .gh-tranche-payment-box .gh-card{display:flex;align-items:flex-start;gap:12px;padding:16px;margin:0 0 10px;background:#fff;border:2px solid #e5e5e5;border-radius:10px;cursor:pointer;}
            .gh-tranche-payment-box .gh-card input[type=radio]{margin-top:4px;accent-color:#6C4CE0;}
            .gh-tranche-payment-box .gh-card--selected{border-color:#6C4CE0;background:#f4f1fb;}
            .gh-tranche-payment-box .gh-card-title{display:block;font-weight:700;font-size:16px;color:#111;}
            .gh-tranche-payment-box .gh-card-price{display:block;font-weight:700;font-size:17px;color:#6C4CE0;margin:2px 0 4px;}
            .gh-tranche-payment-box .gh-card-price .woocommerce-Price-amount{color:inherit;}
            .gh-tranche-payment-box .gh-card-desc{display:block;font-size:13px;color:#555;}
        </style>

        <?php if ( isset( $_GET['gh_error'] ) ) : ?>
            <p style="color:#c0392b;"><?php echo esc_html( urldecode( $_GET['gh_error'] ) ); ?></p>
        <?php endif; ?>

        <div class="gh-tranche-choice">
            <label class="gh-card">
                <input type="radio" name="gh_pay_choice_<?php echo esc_attr( $box_id ); ?>" value="full">
                <span>
                    <span class="gh-card-title"><?php echo $has_paid ? 'Pay Remaining in Full' : 'Pay in Full'; ?></span>
                    <span class="gh-card-price">
                        <?php echo wc_price( $progress['remaining'] ); ?>
                        <?php if ( $registration_due ) : ?> + <?php echo wc_price( $progress['registration_fee'] ); ?> registration<?php endif; ?>
                    </span>
                    <span class="gh-card-desc">One payment. Full access to all course content immediately.</span>
                </span>
            </label>

            <label class="gh-card gh-card--selected">
                <input type="radio" name="gh_pay_choice_<?php echo esc_attr( $box_id ); ?>" value="part" checked>
                <span>
                    <span class="gh-card-title">FlexiLearn Plan</span>
                    <span class="gh-card-price">
                        <?php if ( $registration_due ) : ?><?php echo wc_price( $progress['registration_fee'] ); ?> registration + <?php endif; ?>
                        <?php echo wc_price( $progress['weekly_amount'] ); ?> / week
                        <?php if ( $has_paid ) : ?>· <?php echo esc_html( $progress['weeks_remaining'] ); ?> week<?php echo 1 === (int) $progress['weeks_remaining'] ? '' : 's'; ?> left<?php else : ?>for <?php echo esc_html( $progress['num_weeks'] ); ?> weeks<?php endif; ?>
                    </span>
                    <span class="gh-card-desc">Each <?php echo wc_price( $progress['weekly_amount'] ); ?> paid unlocks one week of content. Prepay ahead anytime.</span>
                </span>
            </label>
        </div>

        <div id="<?php echo esc_attr( $box_id ); ?>-part" class="gh-tranche-part-form" style="margin-top:16px;">
            <form method="post" action="<?php echo esc_url( $form_action ); ?>">
                <input type="hidden" name="gh_tranche_action" value="pay">
                <input type="hidden" name="gh_mode" value="part">
                <input type="hidden" name="course_id" value="<?php echo esc_attr( $course_id ); ?>">
                <?php wp_nonce_field( 'gh_tranche_pay_' . $course_id, 'gh_tranche_nonce' ); ?>

                <label for="<?php echo esc_attr( $box_id ); ?>-amount">Amount to pay now:</label><br>
                <input type="number" step="<?php echo esc_attr( $progress['weekly_amount'] ); ?>" min="<?php echo esc_attr( $progress['weekly_amount'] ); ?>" max="<?php echo esc_attr( $progress['remaining'] ); ?>"
                       name="amount" id="<?php echo esc_attr( $box_id ); ?>-amount" required style="width:100%;padding:8px;margin:8px 0;">
                <p id="<?php echo esc_attr( $box_id ); ?>-weeks-preview" style="color:#555;font-size:13px;margin:4px 0 12px;"></p>

                <button type="submit" style="padding:12px 20px;background:#6C4CE0;color:#fff;border:none;border-radius:6px;cursor:pointer;width:100%;">Continue with FlexiLearn</button>
            </form>
        </div>

        <div id="<?php echo esc_attr( $box_id ); ?>-full" class="gh-tranche-full-form" style="margin-top:16px;display:none;">
            <form method="post" action="<?php echo esc_url( $form_action ); ?>">
                <input type="hidden" name="gh_tranche_action" value="pay">
                <input type="hidden" name="gh_mode" value="full">
                <input type="hidden" name="course_id" value="<?php echo esc_attr( $course_id ); ?>">
                <?php wp_nonce_field( 'gh_tranche_pay_' . $course_id, 'gh_tranche_nonce' ); ?>
                <button type="submit" style="padding:12px 20px;background:#6C4CE0;color:#fff;border:none;border-radius:6px;cursor:pointer;width:100%;">Proceed to Checkout</button>
            </form>
        </div>

    </div>
    <script>
    (function() {
        var box = document.currentScript.previousElementSibling;
        if ( ! box ) return;
        var weekly = <?php echo (float) $progress['weekly_amount']; ?>;
        var remaining = <?php echo (float) $progress['remaining']; ?>;
        var hasPaid = <?php echo $has_paid ? 'true' : 'false'; ?>;
        var symbol = <?php echo wp_json_encode( $symbol ); ?>;
        var radios = box.querySelectorAll('input[name="gh_pay_choice_<?php echo esc_js( $box_id ); ?>"]');
        var partForm = document.getElementById('<?php echo esc_js( $box_id ); ?>-part');
        var fullForm = document.getElementById('<?php echo esc_js( $box_id ); ?>-full');
        var amountInput = document.getElementById('<?php echo esc_js( $box_id ); ?>-amount');
        var preview = document.getElementById('<?php echo esc_js( $box_id ); ?>-weeks-preview');
        var submitBtn = partForm ? partForm.querySelector('button[type="submit"]') : null;

        radios.forEach(function(radio) {
            radio.addEventListener('change', function() {
                radios.forEach(function(r) {
                    r.closest('.gh-card').classList.toggle('gh-card--selected', r.checked);
                });
                if (this.value === 'full') {
                    partForm.style.display = 'none';
                    fullForm.style.display = 'block';
                } else {
                    partForm.style.display = 'block';
                    fullForm.style.display = 'none';
                }
            });
        });

        if (amountInput && preview && weekly > 0) {
            amountInput.addEventListener('input', function() {
                var val = parseFloat(this.value || '0');
                var isValid = false;
                var limitText = (hasPaid ? 'your remaining balance of ' : 'the course price of ') + symbol + remaining.toLocaleString();

                if (val <= 0) {
                    preview.textContent = '';
                } else if (val > remaining + 0.5) {
                    preview.textContent = 'That is more than ' + limitText + '.';
                    preview.style.color = '#c0392b';
                } else if (Math.abs(val % weekly) > 0.01 && Math.abs(weekly - (val % weekly)) > 0.01) {
                    preview.textContent = 'Not a valid amount — must be an exact multiple of the weekly amount.';
                    preview.style.color = '#c0392b';
                } else {
                    preview.textContent = 'This unlocks ' + Math.round(val / weekly) + ' week(s).';
                    preview.style.color = '#2e7d32';
                    isValid = true;
                }

                if (submitBtn) {
                    submitBtn.disabled = val > 0 && ! isValid;
                    submitBtn.style.opacity = submitBtn.disabled ? '0.5' : '1';
                    submitBtn.style.cursor = submitBtn.disabled ? 'not-allowed' : 'pointer';
                }
            });
        }
    })();
    </script>
    <?php
    return ob_get_clean();
}

/**
 * ============================================================
 * 3. HANDLE FORM SUBMISSION — validate, bundle registration fee,
 *    add to cart with custom price, send to checkout.
 * ============================================================
 */
add_action( 'template_redirect', 'gh_handle_flexilearn_payment_submit' );
function gh_handle_flexilearn_payment_submit() {

    if ( ! isset( $_POST['gh_tranche_action'] ) || 'pay' !== $_POST['gh_tranche_action'] ) {
        return;
    }

    $course_id = isset( $_POST['course_id'] ) ? intval( $_POST['course_id'] ) : 0;
    $mode      = isset( $_POST['gh_mode'] ) && 'full' === $_POST['gh_mode'] ? 'full' : 'part';
    $user_id   = get_current_user_id(); // 0 for guests — checkout/CartFlows handles registration.

    if ( ! $course_id || ! wp_verify_nonce( $_POST['gh_tranche_nonce'] ?? '', 'gh_tranche_pay_' . $course_id ) ) {
        wp_die( 'Security check failed. Please go back and try again.' );
    }

    $progress = gh_fl_get_progress( $user_id, $course_id );
    $back_url = wp_get_referer() ? wp_get_referer() : home_url();

    if ( $progress['is_fully_paid'] ) {
        wp_safe_redirect( add_query_arg( 'gh_error', urlencode( 'This course is already fully paid.' ), $back_url ) );
        exit;
    }

    $registration_due = ! $progress['registration_paid'];
    $weeks_amount      = 0;

    if ( 'full' === $mode ) {
        $weeks_amount = $progress['remaining'];
    } else {
        $submitted = isset( $_POST['amount'] ) ? floatval( $_POST['amount'] ) : 0;

        if ( $submitted <= 0 || $progress['weekly_amount'] <= 0 ) {
            wp_safe_redirect( add_query_arg( 'gh_error', urlencode( 'Please enter a valid amount.' ), $back_url ) );
            exit;
        }

        $remainder = fmod( $submitted, $progress['weekly_amount'] );
        $is_exact_multiple = $remainder < 0.5 || ( $progress['weekly_amount'] - $remainder ) < 0.5;

        if ( ! $is_exact_multiple ) {
            $msg = sprintf( 'Your payment must be an exact multiple of the weekly amount (%s). Please adjust the amount.', wp_strip_all_tags( wc_price( $progress['weekly_amount'] ) ) );
            wp_safe_redirect( add_query_arg( 'gh_error', urlencode( $msg ), $back_url ) );
            exit;
        }

        if ( $submitted > $progress['remaining'] + 0.5 ) {
            $limit_msg = $progress['weeks_paid'] > 0 ? 'That amount is more than your remaining balance.' : 'That amount is more than the course price.';
            wp_safe_redirect( add_query_arg( 'gh_error', urlencode( $limit_msg ), $back_url ) );
            exit;
        }

        $weeks_amount = $submitted;
    }

    $registration_fee_amount = $registration_due ? $progress['registration_fee'] : 0;
    $total_charge = $weeks_amount + $registration_fee_amount;

    $product_id = tutor_utils()->get_course_product_id( $course_id );
    if ( ! $product_id ) {
        wp_die( 'This course is not linked to a purchasable product.' );
    }

    WC()->cart->empty_cart();

    $cart_item_key = WC()->cart->add_to_cart( $product_id, 1, 0, array(), array(
        'gh_custom_price'          => $total_charge,
        'gh_course_id'             => $course_id,
        'gh_weeks_amount'          => $weeks_amount,
        'gh_registration_fee_amt'  => $registration_fee_amount,
    ) );

    if ( ! $cart_item_key ) {
        // Pass on WooCommerce's own reason for refusing the item.
        $reason  = 'We could not add your payment to the cart. Please try again.';
        $notices = wc_get_notices( 'error' );
        if ( ! empty( $notices ) ) {
            $first  = reset( $notices );
            $reason = wp_strip_all_tags( is_array( $first ) ? $first['notice'] : $first );
        }
        wc_clear_notices();

        wp_safe_redirect( add_query_arg( 'gh_error', urlencode( $reason ), $back_url ) );
        exit;
    }

    wp_safe_redirect( wc_get_checkout_url() );
    exit;
}

// Force the cart item price to the custom (weeks + registration fee) total.
add_action( 'woocommerce_before_calculate_totals', 'gh_apply_custom_flexilearn_price' );
function gh_apply_custom_flexilearn_price( $cart ) {
    if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
        return;
    }
    foreach ( $cart->get_cart() as $cart_item ) {
        if ( isset( $cart_item['gh_custom_price'] ) ) {
            $cart_item['data']->set_price( floatval( $cart_item['gh_custom_price'] ) );
        }
    }
}

// Carry the breakdown into the actual order line item.
add_action( 'woocommerce_checkout_create_order_line_item', 'gh_save_flexilearn_meta_to_order_item', 10, 4 );
function gh_save_flexilearn_meta_to_order_item( $item, $cart_item_key, $values, $order ) {
    if ( isset( $values['gh_custom_price'] ) ) {
        $item->add_meta_data( '_gh_flexilearn_payment', 'yes' );
        $item->add_meta_data( '_gh_course_id', $values['gh_course_id'] );
        $item->add_meta_data( '_gh_weeks_amount', $values['gh_weeks_amount'] );
        $item->add_meta_data( '_gh_registration_fee_amt', $values['gh_registration_fee_amt'] );
    }
}

/**
 * ============================================================
 * 4. WHEN THE ORDER IS PAID — record weeks paid + registration
 *    fee status, enroll in Tutor, assign the Student role.
 * ============================================================
 */
add_action( 'woocommerce_order_status_changed', 'gh_record_flexilearn_payment', 20, 4 );
function gh_record_flexilearn_payment( $order_id, $status_from, $status_to, $order ) {

    if ( ! in_array( $status_to, array( 'processing', 'completed' ), true ) ) {
        return;
    }

    $user_id = $order->get_user_id();
    if ( ! $user_id ) {
        return;
    }

    foreach ( $order->get_items() as $item ) {
        if ( 'yes' !== $item->get_meta( '_gh_flexilearn_payment' ) ) {
            continue;
        }

        $course_id       = (int) $item->get_meta( '_gh_course_id' );
        $weeks_amount    = (float) $item->get_meta( '_gh_weeks_amount' );
        $reg_fee_amount  = (float) $item->get_meta( '_gh_registration_fee_amt' );

        if ( ! $course_id ) {
            continue;
        }

        // Dedup — don't double-count if this fires more than once for the same order.
        $counted_orders = get_user_meta( $user_id, '_gh_fl_counted_orders_' . $course_id, true );
        $counted_orders = is_array( $counted_orders ) ? $counted_orders : array();
        if ( in_array( $order_id, $counted_orders, true ) ) {
            continue;
        }
        $counted_orders[] = $order_id;
        update_user_meta( $user_id, '_gh_fl_counted_orders_' . $course_id, $counted_orders );

        // Record weeks bought.
        $weekly_amount = gh_get_weekly_amount( $course_id );
        $num_weeks     = gh_get_num_weeks( $course_id );
        $weeks_bought  = $weekly_amount > 0 ? (int) round( $weeks_amount / $weekly_amount ) : 0;

        $current_weeks_paid = gh_get_weeks_paid( $user_id, $course_id );
        $new_weeks_paid     = min( $num_weeks, $current_weeks_paid + $weeks_bought );
        update_user_meta( $user_id, '_gh_fl_weeks_paid_' . $course_id, $new_weeks_paid );

        // Registration fee — also marks this as the student's first payment, so lock in
        // their rate now, protecting them from any course price changes made later.
        if ( $reg_fee_amount > 0 ) {
            update_user_meta( $user_id, '_gh_fl_registration_paid_' . $course_id, 'yes' );
            update_user_meta( $user_id, '_gh_fl_locked_price_' . $course_id, gh_get_course_price( $course_id ) );
            update_user_meta( $user_id, '_gh_fl_locked_weekly_amount_' . $course_id, $weekly_amount );
            update_user_meta( $user_id, '_gh_fl_locked_num_weeks_' . $course_id, $num_weeks );
        }

        // First-payment timestamp (used later for the reminder/lockout timeline).
        if ( ! get_user_meta( $user_id, '_gh_fl_first_payment_time_' . $course_id, true ) ) {
            update_user_meta( $user_id, '_gh_fl_first_payment_time_' . $course_id, time() );
        }

        // Payment log, for reference/debugging.
        $log = get_user_meta( $user_id, '_gh_fl_payment_log_' . $course_id, true );
        $log = is_array( $log ) ? $log : array();
        $log[] = array(
            'order_id'     => $order_id,
            'weeks_amount' => $weeks_amount,
            'weeks_bought' => $weeks_bought,
            'reg_fee'      => $reg_fee_amount,
            'date'         => current_time( 'mysql' ),
        );
        update_user_meta( $user_id, '_gh_fl_payment_log_' . $course_id, $log );

        // Enroll in Tutor LMS (same pattern used throughout this build).
        if ( function_exists( 'tutor_utils' ) ) {
            $already_enrolled = tutor_utils()->is_enrolled( $course_id, $user_id );
            $enrolled_id = $already_enrolled
                ? tutor_utils()->get_enrolled_by_order_id( $order_id, $user_id )
                : tutor_utils()->do_enroll( $course_id, $order_id, $user_id );

            if ( $enrolled_id ) {
                wp_update_post( array( 'ID' => $enrolled_id, 'post_status' => 'completed' ) );
            }
        }

        // Proper Student role, added alongside whatever roles the account already has.
        gh_assign_student_role( $user_id );
    }
}

/**
 * ============================================================
 * 5. CONTENT RESTRICTION — lock lessons/quizzes/assignments
 *    until the student has paid up to the required week.
 * ============================================================
 */
add_action( 'template_redirect', 'gh_enforce_flexilearn_restriction' );
function gh_enforce_flexilearn_restriction() {

    if ( ! is_singular( array( 'lesson', 'tutor_quiz', 'tutor_assignments' ) ) ) {
        return;
    }

    $content_id = get_the_ID();
    $course_id  = gh_get_course_id_from_content( $content_id );
    if ( ! $course_id ) {
        return;
    }

    $num_weeks = gh_get_num_weeks( $course_id );
    if ( $num_weeks < 1 ) {
        return; // Not a FlexiLearn course — nothing to restrict here.
    }

    $unlock_at_week = (int) get_post_meta( $content_id, 'unlock_at_week', true );
    if ( $unlock_at_week <= 1 ) {
        return; // Available from week 1 — nothing to check.
    }

    $user_id = get_current_user_id();
    if ( ! $user_id ) {
        return; // Let Tutor's normal login wall handle guests.
    }

    if ( current_user_can( 'administrator' )
        || ( function_exists( 'tutor_utils' ) && tutor_utils()->is_instructor_of_this_course( $user_id, $course_id ) ) ) {
        return;
    }

    $weeks_paid = gh_get_weeks_paid( $user_id, $course_id );

    if ( $weeks_paid >= $unlock_at_week ) {
        return; // Paid enough weeks to reach this content.
    }

    wp_safe_redirect( gh_get_payment_page_url( $course_id ) );
    exit;
}

/**
 * ============================================================
 * 6. ADMIN PAGE — Tools > FlexiLearn Settings
 *    Course-level settings + per-content week unlock table.
 * ============================================================
 */
add_action( 'admin_menu', function() {
    add_management_page(
        'FlexiLearn Settings',
        'FlexiLearn Settings',
        'manage_options',
        'gh-flexilearn-settings',
        'gh_render_flexilearn_settings_page'
    );
});

function gh_render_flexilearn_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) return;

    // Save course-level settings
    if ( isset( $_POST['gh_course_settings_nonce'] ) && wp_verify_nonce( $_POST['gh_course_settings_nonce'], 'gh_save_course_settings' ) ) {
        $course_id = intval( $_POST['course_id'] ?? 0 );
        if ( $course_id ) {
            update_post_meta( $course_id, 'course_duration_months', max( 0, min( 12, intval( $_POST['course_duration_months'] ?? 0 ) ) ) );
            update_post_meta( $course_id, 'weekly_amount_override', max( 0, floatval( $_POST['weekly_amount_override'] ?? 0 ) ) );
            update_post_meta( $course_id, 'registration_fee', max( 0, floatval( $_POST['registration_fee'] ?? 10000 ) ) );
            echo '<div class="notice notice-success"><p>Course settings saved.</p></div>';
        }
    }

    // Save content unlock settings
    if ( isset( $_POST['gh_unlock_nonce'] ) && wp_verify_nonce( $_POST['gh_unlock_nonce'], 'gh_save_unlock' ) ) {
        $values = isset( $_POST['unlock'] ) && is_array( $_POST['unlock'] ) ? $_POST['unlock'] : array();
        foreach ( $values as $post_id => $week ) {
            update_post_meta( intval( $post_id ), 'unlock_at_week', intval( $week ) );
        }
        echo '<div class="notice notice-success"><p>Unlock settings saved.</p></div>';
    }

    $courses = get_posts( array(
        'post_type'      => 'courses',
        'posts_per_page' => 100,
        'orderby'        => 'title',
        'order'          => 'ASC',
    ) );

    $selected_course = isset( $_GET['course_id'] ) ? intval( $_GET['course_id'] ) : 0;
    ?>
    <div class="wrap">
        <h1>FlexiLearn Settings</h1>
        <p>Set up weekly installments and which week unlocks each piece of content.</p>

        <form method="get">
            <input type="hidden" name="page" value="gh-flexilearn-settings">
            <select name="course_id" onchange="this.form.submit()">
                <option value="">— Select a course —</option>
                <?php foreach ( $courses as $course ) :
                    $weeks = gh_get_num_weeks( $course->ID );
                    ?>
                    <option value="<?php echo esc_attr( $course->ID ); ?>" <?php selected( $selected_course, $course->ID ); ?>>
                        <?php echo esc_html( $course->post_title ); ?> <?php echo $weeks > 0 ? "(FlexiLearn: {$weeks} weeks)" : '(not set up for FlexiLearn)'; ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>

        <?php if ( $selected_course ) :
            $duration_months   = (int) get_post_meta( $selected_course, 'course_duration_months', true );
            $weekly_override   = (float) get_post_meta( $selected_course, 'weekly_amount_override', true );
            $registration_fee  = get_post_meta( $selected_course, 'registration_fee', true );
            $registration_fee  = $registration_fee === '' ? 10000 : (float) $registration_fee;
            $course_price      = gh_get_course_price( $selected_course );
            $num_weeks         = gh_get_num_weeks( $selected_course );
            $auto_weekly       = $num_weeks > 0 && $course_price > 0 ? $course_price / $num_weeks : 0;
            $divides_evenly    = $num_weeks > 0 && $course_price > 0 && abs( $auto_weekly - round( $auto_weekly ) ) < 0.001;
            ?>

            <h2 style="margin-top:30px;">1. Course Payment Settings</h2>
            <p>Course price (from linked product): <strong><?php echo wc_price( $course_price ); ?></strong></p>

            <form method="post">
                <input type="hidden" name="course_id" value="<?php echo esc_attr( $selected_course ); ?>">
                <?php wp_nonce_field( 'gh_save_course_settings', 'gh_course_settings_nonce' ); ?>
                <table class="form-table">
                    <tr>
                        <th><label for="gh_duration">Course Duration (months)</label></th>
                        <td>
                            <select name="course_duration_months" id="gh_duration">
                                <option value="0" <?php selected( $duration_months, 0 ); ?>>— Not a FlexiLearn course —</option>
                                <?php for ( $m = 1; $m <= 12; $m++ ) : ?>
                                    <option value="<?php echo $m; ?>" <?php selected( $duration_months, $m ); ?>><?php echo $m; ?> month<?php echo $m > 1 ? 's' : ''; ?> (<?php echo $m * 4; ?> weeks)</option>
                                <?php endfor; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="gh_weekly_override">Weekly Amount Override</label></th>
                        <td>
                            <input type="number" step="0.01" name="weekly_amount_override" id="gh_weekly_override" value="<?php echo esc_attr( $weekly_override ?: '' ); ?>" placeholder="auto: <?php echo esc_attr( round( $auto_weekly, 2 ) ); ?>" style="width:200px;">
                            <p class="description">
                                Leave blank to auto-calculate as price ÷ weeks.
                                <?php if ( $num_weeks > 0 && $course_price > 0 ) : ?>
                                    Auto value right now: <strong><?php echo wc_price( $auto_weekly ); ?></strong>
                                    <?php if ( ! $divides_evenly ) : ?>
                                        <span style="color:#c0392b;"> — this doesn't divide evenly, please set a manual override.</span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="gh_reg_fee">Registration Fee</label></th>
                        <td>
                            <input type="number" step="0.01" name="registration_fee" id="gh_reg_fee" value="<?php echo esc_attr( $registration_fee ); ?>" style="width:200px;">
                            <p class="description">Charged once, added automatically to the student's first payment (Full or FlexiLearn).</p>
                        </td>
                    </tr>
                </table>
                <p><button type="submit" class="button button-primary">Save Course Settings</button></p>
            </form>

            <?php if ( $num_weeks > 0 ) :
                $topics = get_posts( array(
                    'post_type'   => 'topics',
                    'post_parent' => $selected_course,
                    'numberposts' => 100,
                    'orderby'     => 'menu_order',
                    'order'       => 'ASC',
                ) );
                ?>
                <h2 style="margin-top:30px;">2. Content Unlock Settings</h2>
                <form method="post">
                    <?php wp_nonce_field( 'gh_save_unlock', 'gh_unlock_nonce' ); ?>
                    <table class="widefat striped">
                        <thead>
                            <tr><th>Topic</th><th>Content</th><th>Type</th><th>Unlocks at Week</th></tr>
                        </thead>
                        <tbody>
                        <?php if ( empty( $topics ) ) : ?>
                            <tr><td colspan="4">No topics found under this course.</td></tr>
                        <?php endif; ?>
                        <?php foreach ( $topics as $topic ) :
                            $children = get_posts( array(
                                'post_type'   => array( 'lesson', 'tutor_quiz', 'tutor_assignments' ),
                                'post_parent' => $topic->ID,
                                'numberposts' => 100,
                                'orderby'     => 'menu_order',
                                'order'       => 'ASC',
                            ) );
                            foreach ( $children as $child ) :
                                $current = (int) get_post_meta( $child->ID, 'unlock_at_week', true );
                                if ( ! $current ) $current = 1;
                                ?>
                                <tr>
                                    <td><?php echo esc_html( $topic->post_title ); ?></td>
                                    <td><?php echo esc_html( $child->post_title ); ?></td>
                                    <td><?php echo esc_html( $child->post_type ); ?></td>
                                    <td>
                                        <select name="unlock[<?php echo esc_attr( $child->ID ); ?>]">
                                            <?php for ( $w = 1; $w <= $num_weeks; $w++ ) : ?>
                                                <option value="<?php echo $w; ?>" <?php selected( $current, $w ); ?>>Week <?php echo $w; ?></option>
                                            <?php endfor; ?>
                                        </select>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p><button type="submit" class="button button-primary">Save Unlock Settings</button></p>
                </form>
            <?php endif; ?>

        <?php endif; ?>
    </div>
    <?php
}