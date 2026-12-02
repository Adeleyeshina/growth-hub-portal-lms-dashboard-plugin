<?php
/**
 * Student Portal - Payments, Tuition & Receipts Template (Build 5)
 *
 * Displays real WooCommerce / Paystack & Tutor LMS payment history,
 * pending invoices, enrolled program tuition status, and printable receipts.
 *
 * @package GrowthHubPortal
 * @author Adeleye Shina
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

global $wpdb;

$user_id = get_current_user_id();
$user    = wp_get_current_user();

if ( ! $user_id ) {
    ?>
    <div class="gh-section-card" style="padding: 40px; text-align: center;">
        <h3 style="color: #1B1240; font-family: 'Poppins', sans-serif; margin-top: 0;">
            <?php esc_html_e( 'Access Denied', 'growth-hub' ); ?>
        </h3>
        <p style="color: #6B7280; font-family: 'Lato', sans-serif; margin-bottom: 0;">
            <?php esc_html_e( 'Please log in to view your payment history and receipts.', 'growth-hub' ); ?>
        </p>
    </div>
    <?php
    return;
}

$display_name = $user->display_name ? $user->display_name : $user->user_login;
$user_email   = $user->user_email ? $user->user_email : '';

// Resolve default currency symbol from WooCommerce or Tutor LMS
$default_currency = '$';
if ( function_exists( 'get_woocommerce_currency_symbol' ) ) {
    $default_currency = get_woocommerce_currency_symbol();
} elseif ( function_exists( 'tutor_utils' ) && method_exists( tutor_utils(), 'get_currency_symbol' ) ) {
    $default_currency = tutor_utils()->get_currency_symbol();
}
$default_currency = html_entity_decode( (string) $default_currency, ENT_QUOTES, 'UTF-8' );
if ( '' === trim( $default_currency ) ) {
    $default_currency = '$';
}

// Helper to normalize payment status into clean groups & labels
$gh_normalize_pay_status = function( $raw_status ) {
    $s = strtolower( trim( (string) $raw_status ) );
    $s = str_replace( 'wc-', '', $s );

    if ( in_array( $s, array( 'completed', 'paid', 'approved', 'success' ), true ) ) {
        return array(
            'key'   => 'paid',
            'label' => __( 'Paid', 'growth-hub' ),
            'class' => 'gh-pay-badge-paid',
        );
    }
    if ( 'processing' === $s ) {
        return array(
            'key'   => 'paid',
            'label' => __( 'Paid (Processing)', 'growth-hub' ),
            'class' => 'gh-pay-badge-paid',
        );
    }
    if ( in_array( $s, array( 'pending', 'on-hold', 'unpaid', 'awaiting' ), true ) ) {
        return array(
            'key'   => 'pending',
            'label' => ( 'on-hold' === $s ) ? __( 'On Hold', 'growth-hub' ) : __( 'Pending', 'growth-hub' ),
            'class' => 'gh-pay-badge-pending',
        );
    }
    if ( 'refunded' === $s ) {
        return array(
            'key'   => 'other',
            'label' => __( 'Refunded', 'growth-hub' ),
            'class' => 'gh-pay-badge-refunded',
        );
    }
    if ( in_array( $s, array( 'failed', 'cancelled', 'canceled' ), true ) ) {
        return array(
            'key'   => 'other',
            'label' => ( 'failed' === $s ) ? __( 'Failed', 'growth-hub' ) : __( 'Cancelled', 'growth-hub' ),
            'class' => 'gh-pay-badge-failed',
        );
    }
    return array(
        'key'   => 'other',
        'label' => $s ? ucfirst( str_replace( '-', ' ', $s ) ) : __( 'Recorded', 'growth-hub' ),
        'class' => 'gh-pay-badge-neutral',
    );
};

// 1. Resolve Student Enrolled Courses
$enrolled_courses = array();
if ( function_exists( 'tutor_utils' ) ) {
    $enrolled = array();
    if ( method_exists( tutor_utils(), 'get_enrolled_courses_by_user' ) ) {
        $raw_enrolled = tutor_utils()->get_enrolled_courses_by_user( $user_id );
        if ( is_object( $raw_enrolled ) && isset( $raw_enrolled->posts ) ) {
            $enrolled = $raw_enrolled->posts;
        } elseif ( is_array( $raw_enrolled ) ) {
            $enrolled = $raw_enrolled;
        }
    }
    if ( empty( $enrolled ) && method_exists( tutor_utils(), 'get_enrolled_courses_ids_by_user' ) ) {
        $enrolled = tutor_utils()->get_enrolled_courses_ids_by_user( $user_id );
    }
    if ( ! empty( $enrolled ) && is_array( $enrolled ) ) {
        foreach ( $enrolled as $item ) {
            $p_obj = is_object( $item ) ? $item : get_post( $item );
            if ( $p_obj && 'courses' === $p_obj->post_type ) {
                $enrolled_courses[ $p_obj->ID ] = $p_obj;
            }
        }
    }
}

if ( empty( $enrolled_courses ) && isset( $wpdb->posts ) ) {
    $c_ids = $wpdb->get_col(
        $wpdb->prepare(
            "SELECT DISTINCT post_parent FROM {$wpdb->posts} WHERE post_type = 'tutor_enrolled' AND post_author = %d",
            $user_id
        )
    );
    if ( ! empty( $c_ids ) ) {
        foreach ( $c_ids as $cid ) {
            $p_obj = get_post( $cid );
            if ( $p_obj && 'courses' === $p_obj->post_type ) {
                $enrolled_courses[ $p_obj->ID ] = $p_obj;
            }
        }
    }
}

// Build WooCommerce Product ID -> Course map and normalized Course Title -> ID map
$product_to_course = array();
$title_to_course   = array();
if ( isset( $wpdb->postmeta, $wpdb->posts ) ) {
    $prod_rows = $wpdb->get_results(
        "SELECT pm.post_id AS course_id, pm.meta_value AS product_id, p.post_title AS course_title
         FROM {$wpdb->postmeta} pm
         INNER JOIN {$wpdb->posts} p ON pm.post_id = p.ID
         WHERE pm.meta_key = '_tutor_course_product_id'
           AND pm.meta_value != ''
           AND p.post_type = 'courses'"
    );
    if ( ! empty( $prod_rows ) ) {
        foreach ( $prod_rows as $pr ) {
            $pid = absint( $pr->product_id );
            if ( $pid ) {
                $product_to_course[ $pid ] = array(
                    'course_id'    => (int) $pr->course_id,
                    'course_title' => $pr->course_title,
                );
            }
        }
    }

    $course_title_rows = $wpdb->get_results(
        "SELECT ID, post_title
         FROM {$wpdb->posts}
         WHERE post_type = 'courses'
           AND post_status = 'publish'"
    );
    if ( ! empty( $course_title_rows ) ) {
        foreach ( $course_title_rows as $ctr ) {
            $norm_title = strtolower( trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $ctr->post_title ) ) ) );
            if ( '' !== $norm_title && ! isset( $title_to_course[ $norm_title ] ) ) {
                $title_to_course[ $norm_title ] = (int) $ctr->ID;
            }
        }
    }
}

$resolve_course_id = static function ( $product_id, $item_name, $meta_sources = array() ) use ( $product_to_course, $title_to_course ) {
    $pid = absint( $product_id );
    if ( $pid && isset( $product_to_course[ $pid ] ) ) {
        return (int) $product_to_course[ $pid ]['course_id'];
    }

    $meta_keys = array( '_course_id', 'course_id', '_tutor_course_id', '_flexilearn_course_id' );
    foreach ( (array) $meta_sources as $source ) {
        if ( is_object( $source ) && method_exists( $source, 'get_meta' ) ) {
            foreach ( $meta_keys as $mk ) {
                $cand = absint( $source->get_meta( $mk, true ) );
                if ( $cand && 'courses' === get_post_type( $cand ) ) {
                    return $cand;
                }
            }
        }
    }

    if ( $pid ) {
        if ( 'courses' === get_post_type( $pid ) ) {
            return $pid;
        }
        foreach ( $meta_keys as $mk ) {
            $cand = absint( get_post_meta( $pid, $mk, true ) );
            if ( $cand && 'courses' === get_post_type( $cand ) ) {
                return $cand;
            }
        }
    }

    $norm_item = strtolower( trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $item_name ) ) ) );
    if ( '' !== $norm_item ) {
        if ( isset( $title_to_course[ $norm_item ] ) ) {
            return (int) $title_to_course[ $norm_item ];
        }
        foreach ( $title_to_course as $course_title_norm => $cid ) {
            if ( 0 === strpos( $norm_item, $course_title_norm . ' - ' )
                || 0 === strpos( $norm_item, $course_title_norm . ' (' )
                || 0 === strpos( $norm_item, $course_title_norm . ':' ) ) {
                return (int) $cid;
            }
        }
    }

    return 0;
};

// 2. Collect Real Payment Records (WooCommerce Orders + Native Tutor LMS Orders)
$payments            = array();
$seen_wc_order_ids   = array();
$seen_txn_refs       = array();
$paid_by_course      = array();
$pending_by_course   = array();
$total_paid          = 0.0;
$pending_balance     = 0.0;
$paid_count          = 0;
$pending_orders      = array();

// A. WooCommerce Orders (Paystack, Bank Transfer, Card, etc.)
if ( function_exists( 'wc_get_orders' ) ) {
    $wc_orders_map = array();

    $customer_orders = wc_get_orders(
        array(
            'customer_id' => $user_id,
            'limit'       => 100,
            'orderby'     => 'date',
            'order'       => 'DESC',
        )
    );
    if ( is_array( $customer_orders ) ) {
        foreach ( $customer_orders as $ord ) {
            if ( is_object( $ord ) && method_exists( $ord, 'get_id' ) ) {
                $wc_orders_map[ $ord->get_id() ] = $ord;
            }
        }
    }

    if ( ! empty( $user_email ) ) {
        $email_orders = wc_get_orders(
            array(
                'billing_email' => $user_email,
                'limit'         => 100,
                'orderby'       => 'date',
                'order'         => 'DESC',
            )
        );
        if ( is_array( $email_orders ) ) {
            foreach ( $email_orders as $ord ) {
                if ( is_object( $ord ) && method_exists( $ord, 'get_id' ) ) {
                    $oid_cust = method_exists( $ord, 'get_customer_id' ) ? (int) $ord->get_customer_id() : 0;
                    if ( 0 === $oid_cust || $oid_cust === (int) $user_id ) {
                        $wc_orders_map[ $ord->get_id() ] = $ord;
                    }
                }
            }
        }
    }

    foreach ( $wc_orders_map as $oid => $order ) {
        // Skip refund records masquerading as orders
        if ( ! method_exists( $order, 'get_order_number' ) ) {
            continue;
        }

        $seen_wc_order_ids[ (int) $oid ] = true;

        $raw_status = method_exists( $order, 'get_status' ) ? (string) $order->get_status() : 'pending';
        $norm       = $gh_normalize_pay_status( $raw_status );
        $is_paid    = method_exists( $order, 'is_paid' ) ? (bool) $order->is_paid() : ( 'paid' === $norm['key'] );

        if ( $is_paid && 'paid' !== $norm['key'] && 'refunded' !== strtolower( $raw_status ) ) {
            $norm = $gh_normalize_pay_status( 'completed' );
        }

        $order_currency = method_exists( $order, 'get_currency' ) ? (string) $order->get_currency() : '';
        $sym            = $order_currency
            ? html_entity_decode( (string) get_woocommerce_currency_symbol( $order_currency ), ENT_QUOTES, 'UTF-8' )
            : $default_currency;
        if ( '' === trim( $sym ) ) {
            $sym = $default_currency;
        }

        $amount = (float) $order->get_total();

        $date_created = method_exists( $order, 'get_date_created' ) ? $order->get_date_created() : null;
        $timestamp    = $date_created ? $date_created->getTimestamp() : current_time( 'timestamp' );
        $date_display = date_i18n( 'M j, Y', $timestamp );
        $date_full    = date_i18n( 'M j, Y · g:i A', $timestamp );

        $method_title = method_exists( $order, 'get_payment_method_title' ) ? trim( (string) $order->get_payment_method_title() ) : '';
        if ( '' === $method_title && method_exists( $order, 'get_payment_method' ) ) {
            $method_title = ucfirst( (string) $order->get_payment_method() );
        }
        if ( '' === $method_title ) {
            $method_title = ( $amount <= 0 ) ? __( 'Free / Sponsored', 'growth-hub' ) : __( 'Online Checkout', 'growth-hub' );
        }

        $txn_ref = method_exists( $order, 'get_transaction_id' ) ? trim( (string) $order->get_transaction_id() ) : '';
        if ( '' === $txn_ref && method_exists( $order, 'get_meta' ) ) {
            $txn_ref = trim( (string) $order->get_meta( '_paystack_txnref', true ) );
        }
        if ( '' !== $txn_ref ) {
            $seen_txn_refs[ strtolower( $txn_ref ) ] = true;
        }

        $items_list            = array();
        $item_titles           = array();
        $linked_cids           = array();
        $course_item_totals    = array();
        $course_item_subtotals = array();

        if ( method_exists( $order, 'get_items' ) ) {
            foreach ( $order->get_items() as $item ) {
                $pid       = method_exists( $item, 'get_product_id' ) ? absint( $item->get_product_id() ) : 0;
                $item_name = method_exists( $item, 'get_name' ) ? (string) $item->get_name() : __( 'Program Enrollment', 'growth-hub' );
                $qty       = method_exists( $item, 'get_quantity' ) ? max( 1, (int) $item->get_quantity() ) : 1;
                $item_tot  = method_exists( $item, 'get_total' ) ? (float) $item->get_total() : 0.0;
                $item_sub  = method_exists( $item, 'get_subtotal' ) ? (float) $item->get_subtotal() : $item_tot;

                $cid = $resolve_course_id( $pid, $item_name, array( $item, $order ) );
                if ( $cid ) {
                    $linked_cids[] = $cid;
                    if ( $pid && isset( $product_to_course[ $pid ]['course_title'] ) && '' !== $product_to_course[ $pid ]['course_title'] ) {
                        $item_name = $product_to_course[ $pid ]['course_title'];
                    }
                    $course_item_totals[ $cid ]    = ( isset( $course_item_totals[ $cid ] ) ? $course_item_totals[ $cid ] : 0.0 ) + $item_tot;
                    $course_item_subtotals[ $cid ] = ( isset( $course_item_subtotals[ $cid ] ) ? $course_item_subtotals[ $cid ] : 0.0 ) + max( $item_tot, $item_sub );
                }

                $item_titles[] = $item_name;
                $items_list[]  = array(
                    'name'         => $item_name,
                    'qty'          => $qty,
                    'total'        => $item_tot,
                    'formatted'    => $sym . number_format( $item_tot, 2 ),
                );
            }
        }

        if ( empty( $linked_cids ) ) {
            $fallback_cid = $resolve_course_id( 0, '', array( $order ) );
            if ( $fallback_cid ) {
                $linked_cids[] = $fallback_cid;
            }
        }

        $unique_linked_cids = array_values( array_unique( array_filter( array_map( 'absint', $linked_cids ) ) ) );

        $primary_title = ! empty( $item_titles )
            ? implode( ', ', array_unique( $item_titles ) )
            : sprintf( __( 'Order #%s', 'growth-hub' ), $order->get_order_number() );

        $needs_pay = method_exists( $order, 'needs_payment' )
            ? (bool) $order->needs_payment()
            : in_array( strtolower( str_replace( 'wc-', '', $raw_status ) ), array( 'pending', 'failed' ), true );

        // Route pending / unpaid course orders back to /courses/{course}/ so FlexiLearn can handle part or full balance payments.
        $pay_url = '';
        if ( $needs_pay || 'pending' === $norm['key'] ) {
            if ( ! empty( $unique_linked_cids ) ) {
                $course_permalink = get_permalink( $unique_linked_cids[0] );
                if ( $course_permalink ) {
                    $pay_url = (string) $course_permalink;
                }
            }
            if ( '' === $pay_url && $needs_pay && method_exists( $order, 'get_checkout_payment_url' ) ) {
                $pay_url = (string) $order->get_checkout_payment_url();
            }
        }
        $view_url = method_exists( $order, 'get_view_order_url' ) ? $order->get_view_order_url() : '';

        if ( 'paid' === $norm['key'] ) {
            $total_paid += $amount;
            $paid_count++;
            $order_discount = method_exists( $order, 'get_discount_total' ) ? max( 0.0, (float) $order->get_discount_total() ) : 0.0;
            $multi_course   = count( $unique_linked_cids ) > 1;
            foreach ( $unique_linked_cids as $lcid ) {
                $c_paid = ( $multi_course && isset( $course_item_totals[ $lcid ] ) ) ? $course_item_totals[ $lcid ] : $amount;
                $c_cred = ( $multi_course && isset( $course_item_subtotals[ $lcid ] ) ) ? $course_item_subtotals[ $lcid ] : ( $amount + $order_discount );
                if ( ! isset( $paid_by_course[ $lcid ] ) ) {
                    $paid_by_course[ $lcid ] = array(
                        'amount'   => 0.0,
                        'credited' => 0.0,
                        'date'     => $date_display,
                    );
                }
                $paid_by_course[ $lcid ]['amount']   += $c_paid;
                $paid_by_course[ $lcid ]['credited'] += max( $c_paid, $c_cred );
            }
        } elseif ( 'pending' === $norm['key'] ) {
            $pending_balance += $amount;
            foreach ( $unique_linked_cids as $lcid ) {
                $pending_by_course[ $lcid ] = array(
                    'amount'  => $amount,
                    'pay_url' => '' !== $pay_url ? $pay_url : (string) get_permalink( $lcid ),
                );
            }
        }

        $rec_id = 'wc_' . $oid;
        $record = array(
            'id'             => $rec_id,
            'order_number'   => '#' . $order->get_order_number(),
            'title'          => $primary_title,
            'timestamp'      => $timestamp,
            'date_display'   => $date_display,
            'date_full'      => $date_full,
            'method'         => $method_title,
            'reference'      => $txn_ref ? $txn_ref : 'WC-' . $order->get_order_number(),
            'amount'         => $amount,
            'currency'       => $sym,
            'amount_display' => $sym . number_format( $amount, 2 ),
            'status_key'     => $norm['key'],
            'status_label'   => $norm['label'],
            'status_class'   => $norm['class'],
            'pay_url'        => $pay_url,
            'view_url'       => $view_url,
            'items'          => $items_list,
            'student_name'   => $display_name,
            'student_email'  => $user_email,
        );

        $payments[] = $record;

        if ( 'pending' === $norm['key'] || ( 'failed' === strtolower( str_replace( 'wc-', '', $raw_status ) ) && $pay_url ) ) {
            $pending_orders[] = $record;
        }
    }
}

// B. Native Tutor LMS Orders Table (if active and not already captured via WooCommerce)
$tutor_orders_table      = $wpdb->prefix . 'tutor_orders';
$tutor_order_items_table = $wpdb->prefix . 'tutor_order_items';
$has_tutor_orders        = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $tutor_orders_table ) ) === $tutor_orders_table;

if ( $has_tutor_orders ) {
    $has_tutor_items = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $tutor_order_items_table ) ) === $tutor_order_items_table;
    $t_orders        = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT * FROM {$tutor_orders_table} WHERE user_id = %d ORDER BY id DESC LIMIT 100",
            $user_id
        )
    );

    if ( ! empty( $t_orders ) ) {
        foreach ( $t_orders as $to ) {
            $to_id  = isset( $to->id ) ? (int) $to->id : 0;
            $to_ref = ! empty( $to->transaction_id ) ? trim( (string) $to->transaction_id ) : '';
            if ( $to_id && isset( $seen_wc_order_ids[ $to_id ] ) ) {
                continue;
            }
            if ( '' !== $to_ref && isset( $seen_txn_refs[ strtolower( $to_ref ) ] ) ) {
                continue;
            }

            $raw_pay_status = ! empty( $to->payment_status )
                ? $to->payment_status
                : ( ! empty( $to->order_status ) ? $to->order_status : 'pending' );
            $norm = $gh_normalize_pay_status( $raw_pay_status );

            $amount = 0.0;
            if ( isset( $to->total_price ) ) {
                $amount = (float) $to->total_price;
            } elseif ( isset( $to->net_amount ) ) {
                $amount = (float) $to->net_amount;
            } elseif ( isset( $to->subtotal_price ) ) {
                $amount = (float) $to->subtotal_price;
            }

            $raw_date     = ! empty( $to->created_at_gmt ) ? $to->created_at_gmt : ( ! empty( $to->created_at ) ? $to->created_at : current_time( 'mysql' ) );
            $timestamp    = strtotime( $raw_date ) ? strtotime( $raw_date ) : current_time( 'timestamp' );
            $date_display = date_i18n( 'M j, Y', $timestamp );
            $date_full    = date_i18n( 'M j, Y · g:i A', $timestamp );

            $method_title = ! empty( $to->payment_method )
                ? ucwords( str_replace( array( '-', '_' ), ' ', (string) $to->payment_method ) )
                : __( 'Tutor LMS Checkout', 'growth-hub' );

            $items_list  = array();
            $item_titles = array();
            $linked_cids = array();

            if ( $has_tutor_items && $to_id ) {
                $t_items = $wpdb->get_results(
                    $wpdb->prepare(
                        "SELECT * FROM {$tutor_order_items_table} WHERE order_id = %d",
                        $to_id
                    )
                );
                if ( ! empty( $t_items ) ) {
                    foreach ( $t_items as $ti ) {
                        $item_cid   = isset( $ti->item_id ) ? (int) $ti->item_id : 0;
                        $item_title = $item_cid ? get_the_title( $item_cid ) : '';
                        if ( '' === $item_title ) {
                            $item_title = __( 'Course Enrollment', 'growth-hub' );
                        }
                        $item_price = isset( $ti->sale_price ) && (float) $ti->sale_price > 0
                            ? (float) $ti->sale_price
                            : ( isset( $ti->regular_price ) ? (float) $ti->regular_price : $amount );

                        if ( $item_cid ) {
                            $linked_cids[] = $item_cid;
                        }
                        $item_titles[] = $item_title;
                        $items_list[]  = array(
                            'name'      => $item_title,
                            'qty'       => 1,
                            'total'     => $item_price,
                            'formatted' => $default_currency . number_format( $item_price, 2 ),
                        );
                    }
                }
            }

            if ( empty( $items_list ) ) {
                $items_list[] = array(
                    'name'      => sprintf( __( 'Growth Hub Order #%d', 'growth-hub' ), $to_id ),
                    'qty'       => 1,
                    'total'     => $amount,
                    'formatted' => $default_currency . number_format( $amount, 2 ),
                );
            }

            $primary_title = ! empty( $item_titles )
                ? implode( ', ', array_unique( $item_titles ) )
                : sprintf( __( 'Growth Hub Order #%d', 'growth-hub' ), $to_id );

            $tutor_pay_url = '';
            if ( 'pending' === $norm['key'] || 'failed' === strtolower( str_replace( 'wc-', '', (string) $raw_pay_status ) ) ) {
                if ( ! empty( $linked_cids ) ) {
                    $course_permalink = get_permalink( $linked_cids[0] );
                    if ( $course_permalink ) {
                        $tutor_pay_url = (string) $course_permalink;
                    }
                }
                if ( '' === $tutor_pay_url && function_exists( 'tutor_utils' ) && method_exists( tutor_utils(), 'get_option' ) ) {
                    $tutor_checkout_pid = absint( tutor_utils()->get_option( 'tutor_checkout_page_id' ) );
                    if ( $tutor_checkout_pid ) {
                        $tutor_pay_url = add_query_arg( array( 'order_id' => $to_id ), get_permalink( $tutor_checkout_pid ) );
                    }
                }
            }

            if ( 'paid' === $norm['key'] ) {
                $total_paid += $amount;
                $paid_count++;
                foreach ( array_unique( $linked_cids ) as $lcid ) {
                    if ( ! isset( $paid_by_course[ $lcid ] ) ) {
                        $paid_by_course[ $lcid ] = array(
                            'amount' => 0.0,
                            'date'   => $date_display,
                        );
                    }
                    $paid_by_course[ $lcid ]['amount'] += $amount;
                }
            } elseif ( 'pending' === $norm['key'] ) {
                $pending_balance += $amount;
                foreach ( array_unique( $linked_cids ) as $lcid ) {
                    $pending_by_course[ $lcid ] = array(
                        'amount'  => $amount,
                        'pay_url' => $tutor_pay_url,
                    );
                }
            }

            $record = array(
                'id'             => 'tutor_' . $to_id,
                'order_number'   => '#GH-' . $to_id,
                'title'          => $primary_title,
                'timestamp'      => $timestamp,
                'date_display'   => $date_display,
                'date_full'      => $date_full,
                'method'         => $method_title,
                'reference'      => $to_ref ? $to_ref : 'GH-' . $to_id,
                'amount'         => $amount,
                'currency'       => $default_currency,
                'amount_display' => $default_currency . number_format( $amount, 2 ),
                'status_key'     => $norm['key'],
                'status_label'   => $norm['label'],
                'status_class'   => $norm['class'],
                'pay_url'        => $tutor_pay_url,
                'view_url'       => '',
                'items'          => $items_list,
                'student_name'   => $display_name,
                'student_email'  => $user_email,
            );

            $payments[] = $record;
            if ( 'pending' === $norm['key'] || '' !== $tutor_pay_url ) {
                $pending_orders[] = $record;
            }
        }
    }
}

// Sort merged payment records newest-first
usort(
    $payments,
    function( $a, $b ) {
        return $b['timestamp'] <=> $a['timestamp'];
    }
);

// 3. Build Enrolled Program Tuition / Enrollment Plan Status
$course_plans = array();
foreach ( $enrolled_courses as $cid => $c_post ) {
    $cohort = trim( (string) get_post_meta( $cid, '_gh_cohort', true ) );
    if ( '' === $cohort ) {
        $cat_terms = wp_get_post_terms( $cid, 'course-category', array( 'fields' => 'names' ) );
        $cohort    = ( ! empty( $cat_terms ) && ! is_wp_error( $cat_terms ) ) ? $cat_terms[0] : __( 'Training Track', 'growth-hub' );
    }

    $course_fee = 0.0;
    if ( function_exists( 'tutor_utils' ) && method_exists( tutor_utils(), 'get_raw_course_price' ) ) {
        $price_obj = tutor_utils()->get_raw_course_price( $cid );
        if ( is_object( $price_obj ) ) {
            $sale_p     = isset( $price_obj->sale_price ) ? (float) $price_obj->sale_price : 0.0;
            $reg_p      = isset( $price_obj->regular_price ) ? (float) $price_obj->regular_price : 0.0;
            $course_fee = ( $sale_p > 0 ) ? $sale_p : $reg_p;
        }
    }
    if ( $course_fee <= 0 ) {
        $linked_wc_pid = absint( get_post_meta( $cid, '_tutor_course_product_id', true ) );
        if ( $linked_wc_pid && function_exists( 'wc_get_product' ) ) {
            $wc_prod = wc_get_product( $linked_wc_pid );
            if ( $wc_prod && method_exists( $wc_prod, 'get_price' ) ) {
                $course_fee = (float) $wc_prod->get_price();
            }
        }
    }

    $effective_course_fee = (float) $course_fee;
    if ( function_exists( 'wc_get_product' ) ) {
        $wc_prod_id = absint( get_post_meta( $cid, '_tutor_course_product_id', true ) );
        if ( $wc_prod_id ) {
            $wc_prod = wc_get_product( $wc_prod_id );
            if ( $wc_prod && is_object( $wc_prod ) && method_exists( $wc_prod, 'get_price' ) ) {
                $wc_price = (float) $wc_prod->get_price();
                if ( $wc_price > 0 && ( $effective_course_fee <= 0 || $wc_price < $effective_course_fee ) ) {
                    $effective_course_fee = $wc_price;
                }
            }
        }
    }

    $plan_status_label = __( 'Active Enrollment', 'growth-hub' );
    $plan_status_class = 'gh-pay-badge-neutral';
    $plan_meta_text    = __( 'Direct / Sponsored Access', 'growth-hub' );
    $fee_display       = $effective_course_fee > 0 ? ( $default_currency . number_format( $effective_course_fee, 2 ) ) : __( 'Free / Sponsored', 'growth-hub' );
    $plan_pay_url      = '';
    $plan_pay_label    = __( 'Pay Now', 'growth-hub' );
    $course_permalink  = (string) get_permalink( $cid );

    if ( isset( $paid_by_course[ $cid ] ) ) {
        $paid_amt     = (float) $paid_by_course[ $cid ]['amount'];
        $credited_amt = isset( $paid_by_course[ $cid ]['credited'] ) ? (float) $paid_by_course[ $cid ]['credited'] : $paid_amt;
        $is_part_paid = ( $effective_course_fee > 0 && $paid_amt > 0 && ( $credited_amt + 0.01 ) < $effective_course_fee );

        if ( $is_part_paid ) {
            $remaining_amt     = max( 0.0, $effective_course_fee - $credited_amt );
            $plan_status_label = __( 'Part Paid', 'growth-hub' );
            $plan_status_class = 'gh-pay-badge-pending';
            $fee_display       = $default_currency . number_format( $remaining_amt, 2 );
            $plan_pay_url      = $course_permalink;
            $plan_pay_label    = __( 'Pay Balance', 'growth-hub' );

            if ( isset( $pending_by_course[ $cid ] ) ) {
                $plan_meta_text = sprintf(
                    __( 'Paid %1$s of %2$s · Checkout pending', 'growth-hub' ),
                    $default_currency . number_format( $paid_amt, 2 ),
                    $default_currency . number_format( $effective_course_fee, 2 )
                );
            } else {
                $plan_meta_text = sprintf(
                    __( 'Paid %1$s of %2$s · Balance due', 'growth-hub' ),
                    $default_currency . number_format( $paid_amt, 2 ),
                    $default_currency . number_format( $effective_course_fee, 2 )
                );
                $pending_balance += $remaining_amt;
                $pending_orders[] = array(
                    'id'             => 'course_balance_' . $cid,
                    'order_number'   => __( 'Balance Due', 'growth-hub' ),
                    'title'          => $c_post->post_title,
                    'amount_display' => $fee_display,
                    'pay_url'        => $course_permalink,
                );
            }
        } else {
            $plan_status_label = __( 'Paid in Full', 'growth-hub' );
            $plan_status_class = 'gh-pay-badge-paid';
            $plan_meta_text    = sprintf( __( 'Verified on %s', 'growth-hub' ), $paid_by_course[ $cid ]['date'] );
            if ( $paid_amt > 0 ) {
                $fee_display = $default_currency . number_format( $paid_amt, 2 );
            }
        }
    } elseif ( isset( $pending_by_course[ $cid ] ) ) {
        $plan_status_label = __( 'Payment Pending', 'growth-hub' );
        $plan_status_class = 'gh-pay-badge-pending';
        $plan_meta_text    = __( 'Awaiting checkout completion', 'growth-hub' );
        $fee_display       = $default_currency . number_format( $pending_by_course[ $cid ]['amount'], 2 );
        $plan_pay_url      = ! empty( $pending_by_course[ $cid ]['pay_url'] ) ? $pending_by_course[ $cid ]['pay_url'] : $course_permalink;
    }

    $course_plans[] = array(
        'course_id'    => $cid,
        'title'        => $c_post->post_title,
        'cohort'       => strtoupper( $cohort ),
        'fee_display'  => $fee_display,
        'status_label' => $plan_status_label,
        'status_class' => $plan_status_class,
        'meta_text'    => $plan_meta_text,
        'pay_url'      => $plan_pay_url,
        'pay_label'    => $plan_pay_label,
        'course_url'   => $course_permalink,
    );
}

$total_transactions   = count( $payments );
$enrolled_track_count = count( $course_plans );
$receipts_lookup      = array();
foreach ( $payments as $p ) {
    $receipts_lookup[ $p['id'] ] = $p;
}
?>

<div class="gh-student-payments-canvas" id="gh-student-payments-container">
    <style>
    /* Scoped Student Payments Styles (#1B1240, #632FD1, #D8D2EE) */
    .gh-student-payments-canvas {
        --gh-primary: #632FD1;
        --gh-primary-hover: #5224B8;
        --gh-dark: #1B1240;
        --gh-border: #EBE7F7;
        --gh-tint: #D8D2EE;
        --gh-muted: #6B7280;
        --gh-font-h: 'Poppins', sans-serif;
        --gh-font-b: 'Lato', sans-serif;
        width: 100% !important;
        max-width: 100% !important;
        box-sizing: border-box !important;
        display: flex !important;
        flex-direction: column !important;
        gap: 24px !important;
        font-family: var(--gh-font-b) !important;
        color: #1B1240 !important;
    }

    .gh-student-payments-canvas *,
    .gh-student-payments-canvas *::before,
    .gh-student-payments-canvas *::after {
        box-sizing: border-box !important;
    }

    /* Header */
    .gh-pay-header {
        display: flex !important;
        justify-content: space-between !important;
        align-items: flex-end !important;
        gap: 16px !important;
        flex-wrap: wrap !important;
    }

    .gh-pay-eyebrow {
        display: inline-flex !important;
        align-items: center !important;
        gap: 6px !important;
        padding: 4px 12px !important;
        background: #EDE8F8 !important;
        color: #632FD1 !important;
        border-radius: 9999px !important;
        font-family: var(--gh-font-h) !important;
        font-size: 11px !important;
        font-weight: 700 !important;
        letter-spacing: 0.05em !important;
        text-transform: uppercase !important;
        margin-bottom: 8px !important;
    }

    .gh-pay-title {
        font-family: var(--gh-font-h) !important;
        font-size: 26px !important;
        font-weight: 800 !important;
        color: #1B1240 !important;
        margin: 0 0 6px 0 !important;
        line-height: 1.2 !important;
        letter-spacing: -0.02em !important;
    }

    .gh-pay-subtitle {
        font-size: 14px !important;
        color: #6B7280 !important;
        margin: 0 !important;
        line-height: 1.5 !important;
        max-width: 660px !important;
    }

    .gh-pay-header-meta {
        display: inline-flex !important;
        align-items: center !important;
        gap: 8px !important;
        padding: 8px 14px !important;
        background: #FFFFFF !important;
        border: 1px solid #EBE7F7 !important;
        border-radius: 999px !important;
        font-size: 12.5px !important;
        font-weight: 600 !important;
        color: #4B5563 !important;
        box-shadow: 0 2px 8px rgba(27, 18, 64, 0.03) !important;
        white-space: nowrap !important;
    }

    /* 4 Dark Metric Cards (#1B1240) */
    .gh-pay-kpi-grid {
        display: grid !important;
        grid-template-columns: repeat(4, minmax(0, 1fr)) !important;
        gap: 16px !important;
        width: 100% !important;
    }

    .gh-pay-kpi-card {
        background: linear-gradient(145deg, #1B1240 0%, #271A5A 100%) !important;
        border-radius: 16px !important;
        padding: 20px 18px !important;
        color: #FFFFFF !important;
        display: flex !important;
        flex-direction: column !important;
        justify-content: space-between !important;
        min-height: 112px !important;
        min-width: 0 !important;
        box-shadow: 0 8px 22px rgba(27, 18, 64, 0.12) !important;
        border: 1px solid rgba(216, 210, 238, 0.12) !important;
    }

    .gh-pay-kpi-num {
        font-family: var(--gh-font-h) !important;
        font-size: 24px !important;
        font-weight: 700 !important;
        color: #FFFFFF !important;
        line-height: 1.15 !important;
        margin-bottom: 10px !important;
        overflow-wrap: break-word !important;
    }

    .gh-pay-kpi-num.is-amber {
        color: #FCD34D !important;
    }

    .gh-pay-kpi-num.is-emerald {
        color: #34D399 !important;
    }

    .gh-pay-kpi-label {
        font-size: 12px !important;
        font-weight: 600 !important;
        color: #D8D2EE !important;
        line-height: 1.3 !important;
    }

    /* Pending Invoice Action Banner */
    .gh-pay-alert-banner {
        background: #FFFBEB !important;
        border: 1.5px solid #FCD34D !important;
        border-radius: 16px !important;
        padding: 18px 22px !important;
        display: flex !important;
        align-items: center !important;
        justify-content: space-between !important;
        gap: 16px !important;
        flex-wrap: wrap !important;
    }

    .gh-pay-alert-left {
        display: flex !important;
        align-items: flex-start !important;
        gap: 14px !important;
        flex: 1 1 260px !important;
        min-width: 0 !important;
    }

    .gh-pay-alert-icon {
        width: 40px !important;
        height: 40px !important;
        border-radius: 10px !important;
        background: #FEF3C7 !important;
        color: #B45309 !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        flex-shrink: 0 !important;
    }

    .gh-pay-alert-title {
        font-family: var(--gh-font-h) !important;
        font-size: 15px !important;
        font-weight: 700 !important;
        color: #78350F !important;
        margin: 0 0 4px 0 !important;
    }

    .gh-pay-alert-desc {
        font-size: 13px !important;
        color: #92400E !important;
        margin: 0 !important;
        line-height: 1.45 !important;
    }

    a.gh-pay-btn-now,
    button.gh-pay-btn-now {
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        gap: 6px !important;
        background: #632FD1 !important;
        color: #FFFFFF !important;
        border: none !important;
        border-radius: 10px !important;
        padding: 10px 18px !important;
        min-height: 0 !important;
        height: auto !important;
        line-height: 1.25 !important;
        font-family: var(--gh-font-h) !important;
        font-size: 13px !important;
        font-weight: 600 !important;
        text-decoration: none !important;
        cursor: pointer !important;
        white-space: nowrap !important;
        box-shadow: 0 4px 12px rgba(99, 47, 209, 0.25) !important;
        transition: background 0.15s ease !important;
    }

    a.gh-pay-btn-now:hover,
    button.gh-pay-btn-now:hover {
        background: #5224B8 !important;
        color: #FFFFFF !important;
    }

    /* Section Card Overrides */
    .gh-pay-card {
        background: #FFFFFF !important;
        border: 1px solid #EBE7F7 !important;
        border-radius: 16px !important;
        padding: 24px !important;
        box-shadow: 0 4px 18px rgba(27, 18, 64, 0.03) !important;
        margin-bottom: 0 !important;
    }

    .gh-pay-card-head {
        display: flex !important;
        justify-content: space-between !important;
        align-items: center !important;
        gap: 12px !important;
        flex-wrap: wrap !important;
        margin-bottom: 18px !important;
    }

    .gh-pay-card-head h2 {
        font-family: var(--gh-font-h) !important;
        font-size: 18px !important;
        font-weight: 700 !important;
        color: #1B1240 !important;
        margin: 0 !important;
        line-height: 1.3 !important;
    }

    .gh-pay-card-sub {
        font-size: 12.5px !important;
        color: #6B7280 !important;
    }

    /* Program Plans Grid */
    .gh-pay-plans-grid {
        display: grid !important;
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        gap: 14px !important;
    }

    .gh-pay-plan-item {
        background: #FAF9FE !important;
        border: 1px solid #EBE7F7 !important;
        border-radius: 14px !important;
        padding: 16px 18px !important;
        display: flex !important;
        justify-content: space-between !important;
        align-items: flex-start !important;
        gap: 12px !important;
        min-width: 0 !important;
    }

    .gh-pay-plan-info {
        min-width: 0 !important;
        flex: 1 1 auto !important;
    }

    .gh-pay-plan-cohort {
        display: inline-block !important;
        font-size: 10.5px !important;
        font-weight: 700 !important;
        letter-spacing: 0.05em !important;
        color: #632FD1 !important;
        background: #EDE8F8 !important;
        padding: 3px 9px !important;
        border-radius: 999px !important;
        margin-bottom: 8px !important;
    }

    .gh-pay-plan-title {
        font-family: var(--gh-font-h) !important;
        font-size: 14.5px !important;
        font-weight: 700 !important;
        color: #1B1240 !important;
        margin: 0 0 4px 0 !important;
        line-height: 1.35 !important;
        overflow-wrap: break-word !important;
    }

    .gh-pay-plan-meta {
        font-size: 12px !important;
        color: #6B7280 !important;
    }

    .gh-pay-plan-right {
        display: flex !important;
        flex-direction: column !important;
        align-items: flex-end !important;
        gap: 6px !important;
        flex-shrink: 0 !important;
    }

    .gh-pay-plan-amount {
        font-family: var(--gh-font-h) !important;
        font-size: 15px !important;
        font-weight: 700 !important;
        color: #1B1240 !important;
        white-space: nowrap !important;
    }

    /* Filter Toolbar */
    .gh-pay-toolbar {
        display: flex !important;
        justify-content: space-between !important;
        align-items: center !important;
        gap: 14px !important;
        flex-wrap: wrap !important;
        margin-bottom: 18px !important;
        min-width: 0 !important;
        max-width: 100% !important;
    }

    .gh-pay-pills {
        display: flex !important;
        align-items: center !important;
        gap: 8px !important;
        flex-wrap: nowrap !important;
        max-width: 100% !important;
        min-width: 0 !important;
        overflow-x: auto !important;
        -webkit-overflow-scrolling: touch !important;
        scrollbar-width: none !important;
        -ms-overflow-style: none !important;
        padding-bottom: 2px !important;
    }

    .gh-pay-pills::-webkit-scrollbar {
        display: none !important;
    }

    button.gh-pay-filter-btn {
        background: #F4F1FB !important;
        color: #4B5563 !important;
        border: 1px solid #E5E0F5 !important;
        border-radius: 9999px !important;
        padding: 7px 14px !important;
        margin: 0 !important;
        min-height: 0 !important;
        height: auto !important;
        line-height: 1.25 !important;
        font-family: var(--gh-font-h) !important;
        font-size: 12px !important;
        font-weight: 600 !important;
        white-space: nowrap !important;
        flex: 0 0 auto !important;
        cursor: pointer !important;
        box-shadow: none !important;
        transition: all 0.15s ease !important;
    }

    button.gh-pay-filter-btn:hover {
        background: #EDE8F8 !important;
        border-color: #632FD1 !important;
        color: #632FD1 !important;
    }

    button.gh-pay-filter-btn.active,
    button.gh-pay-filter-btn.active:hover {
        background: #632FD1 !important;
        border-color: #632FD1 !important;
        color: #FFFFFF !important;
        box-shadow: 0 3px 10px rgba(99, 47, 209, 0.25) !important;
    }

    /* Search Bar - Identical to My Courses Search */
    .gh-courses-search-wrap,
    .gh-pay-search-box {
        display: flex !important;
        align-items: center !important;
        gap: 10px !important;
        background: #FFFFFF !important;
        border: 1.5px solid #D8D2EE !important;
        border-radius: 14px !important;
        padding: 0 16px !important;
        height: 46px !important;
        min-height: 46px !important;
        max-height: 46px !important;
        min-width: 280px !important;
        flex-grow: 1 !important;
        max-width: 380px !important;
        box-sizing: border-box !important;
        transition: border-color 0.2s ease, box-shadow 0.2s ease !important;
        overflow: hidden !important;
    }

    .gh-courses-search-wrap svg,
    .gh-pay-search-box svg {
        flex-shrink: 0 !important;
        display: block !important;
    }

    .gh-courses-search-wrap:focus-within,
    .gh-pay-search-box:focus-within {
        border-color: #632FD1 !important;
        background: #FFFFFF !important;
        box-shadow: 0 0 0 3px rgba(99, 47, 209, 0.12) !important;
    }

    .gh-portal-wrapper .gh-courses-search-wrap input,
    .gh-portal-wrapper .gh-courses-search-wrap input[type="text"],
    .gh-portal-wrapper .gh-courses-search-wrap input[type="search"],
    .gh-portal-wrapper .gh-pay-search-box input,
    .gh-portal-wrapper .gh-pay-search-box input[type="text"],
    .gh-portal-wrapper .gh-pay-search-box input[type="search"],
    .gh-portal-wrapper input.gh-course-search-input,
    .gh-portal-wrapper #ghPaySearchInput,
    .gh-pay-search-box input,
    .gh-pay-search-box input[type="text"],
    .gh-pay-search-box input[type="search"],
    .gh-course-search-input,
    #ghPaySearchInput {
        width: 100% !important;
        border: 0 !important;
        border-style: none !important;
        outline: 0 !important;
        outline: none !important;
        background: transparent !important;
        background-color: transparent !important;
        box-shadow: none !important;
        -webkit-box-shadow: none !important;
        border-radius: 0 !important;
        padding: 0 !important;
        margin: 0 !important;
        height: 100% !important;
        min-height: 0 !important;
        line-height: 44px !important;
        font-family: var(--gh-font-b) !important;
        font-size: 13.5px !important;
        color: #1B1240 !important;
        -webkit-appearance: none !important;
    }

    .gh-portal-wrapper .gh-courses-search-wrap input:focus,
    .gh-portal-wrapper .gh-pay-search-box input:focus,
    .gh-portal-wrapper input.gh-course-search-input:focus,
    .gh-portal-wrapper #ghPaySearchInput:focus,
    .gh-pay-search-box input:focus,
    .gh-pay-search-box input[type="text"]:focus,
    .gh-course-search-input:focus,
    #ghPaySearchInput:focus {
        border: 0 !important;
        border-style: none !important;
        outline: 0 !important;
        outline: none !important;
        background: transparent !important;
        background-color: transparent !important;
        box-shadow: none !important;
        -webkit-box-shadow: none !important;
    }

    /* Status Badges */
    .gh-pay-badge {
        display: inline-block !important;
        padding: 4px 11px !important;
        border-radius: 9999px !important;
        font-family: var(--gh-font-h) !important;
        font-size: 11px !important;
        font-weight: 700 !important;
        line-height: 1.25 !important;
        white-space: nowrap !important;
    }

    .gh-pay-badge-paid {
        background: #E8F8F0 !important;
        color: #047857 !important;
    }

    .gh-pay-badge-pending {
        background: #FEF3C7 !important;
        color: #B45309 !important;
    }

    .gh-pay-badge-failed {
        background: #FEE2E2 !important;
        color: #B91C1C !important;
    }

    .gh-pay-badge-refunded {
        background: #EDE9FE !important;
        color: #5B21B6 !important;
    }

    .gh-pay-badge-neutral {
        background: #F3F4F6 !important;
        color: #374151 !important;
    }

    /* Receipt & Pay Action Buttons */
    button.gh-pay-receipt-btn {
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        gap: 6px !important;
        background: #F4F1FB !important;
        color: #632FD1 !important;
        border: 1px solid #D8D2EE !important;
        border-radius: 8px !important;
        padding: 6px 12px !important;
        margin: 0 !important;
        min-height: 0 !important;
        height: auto !important;
        line-height: 1.2 !important;
        font-family: var(--gh-font-h) !important;
        font-size: 12px !important;
        font-weight: 600 !important;
        cursor: pointer !important;
        box-shadow: none !important;
        white-space: nowrap !important;
    }

    button.gh-pay-receipt-btn:hover {
        background: #632FD1 !important;
        border-color: #632FD1 !important;
        color: #FFFFFF !important;
    }

    .gh-pay-table-course {
        font-weight: 600 !important;
        color: #1B1240 !important;
        display: block !important;
        max-width: 240px !important;
        white-space: normal !important;
        line-height: 1.35 !important;
    }

    .gh-pay-method-sub {
        display: block !important;
        font-size: 11.5px !important;
        color: #6B7280 !important;
        margin-top: 2px !important;
    }

    /* Mobile Payment Cards List (hidden on desktop) */
    .gh-pay-mobile-list {
        display: none !important;
        flex-direction: column !important;
        gap: 12px !important;
    }

    .gh-pay-mobile-card {
        background: #FAF9FE !important;
        border: 1px solid #EBE7F7 !important;
        border-radius: 14px !important;
        padding: 15px !important;
        display: flex !important;
        flex-direction: column !important;
        gap: 10px !important;
    }

    .gh-pay-mob-top {
        display: flex !important;
        justify-content: space-between !important;
        align-items: center !important;
        gap: 8px !important;
    }

    .gh-pay-mob-order {
        font-family: var(--gh-font-h) !important;
        font-size: 13px !important;
        font-weight: 700 !important;
        color: #632FD1 !important;
    }

    .gh-pay-mob-title {
        font-family: var(--gh-font-h) !important;
        font-size: 14.5px !important;
        font-weight: 700 !important;
        color: #1B1240 !important;
        line-height: 1.35 !important;
    }

    .gh-pay-mob-meta {
        display: grid !important;
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        gap: 8px 12px !important;
        padding: 10px 0 !important;
        border-top: 1px dashed #DFD9F2 !important;
        border-bottom: 1px dashed #DFD9F2 !important;
        font-size: 12px !important;
    }

    .gh-pay-mob-label {
        display: block !important;
        font-size: 10.5px !important;
        font-weight: 700 !important;
        text-transform: uppercase !important;
        letter-spacing: 0.04em !important;
        color: #6B7280 !important;
        margin-bottom: 2px !important;
    }

    .gh-pay-mob-val {
        color: #1B1240 !important;
        font-weight: 600 !important;
        overflow-wrap: break-word !important;
    }

    .gh-pay-mob-actions {
        display: flex !important;
        gap: 8px !important;
        flex-wrap: wrap !important;
    }

    .gh-pay-mob-actions button.gh-pay-receipt-btn,
    .gh-pay-mob-actions a.gh-pay-btn-now {
        flex: 1 1 120px !important;
        padding: 9px 12px !important;
        justify-content: center !important;
    }

    /* Empty State */
    .gh-pay-empty {
        text-align: center !important;
        padding: 46px 20px !important;
    }

    .gh-pay-empty-icon {
        width: 58px !important;
        height: 58px !important;
        border-radius: 16px !important;
        background: #F4F1FB !important;
        color: #632FD1 !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        margin-bottom: 14px !important;
    }

    .gh-pay-empty h3 {
        font-family: var(--gh-font-h) !important;
        font-size: 17px !important;
        font-weight: 700 !important;
        color: #1B1240 !important;
        margin: 0 0 6px 0 !important;
    }

    .gh-pay-empty p {
        font-size: 13.5px !important;
        color: #6B7280 !important;
        max-width: 440px !important;
        margin: 0 auto 18px auto !important;
        line-height: 1.5 !important;
    }

    a.gh-pay-browse-btn {
        display: inline-flex !important;
        align-items: center !important;
        gap: 6px !important;
        background: #632FD1 !important;
        color: #FFFFFF !important;
        text-decoration: none !important;
        padding: 10px 18px !important;
        border-radius: 10px !important;
        font-family: var(--gh-font-h) !important;
        font-size: 13px !important;
        font-weight: 600 !important;
    }

    /* Privacy Notice */
    .gh-pay-notice {
        background: #F4F1FB !important;
        border: 1px solid #ECE8F7 !important;
        border-radius: 12px !important;
        padding: 14px 18px !important;
        font-size: 12.5px !important;
        color: #4B5563 !important;
        line-height: 1.45 !important;
    }

    /* Receipt Modal (#gh-receipt-modal) */
    #gh-receipt-modal.gh-modal-overlay {
        display: none !important;
        position: fixed !important;
        top: 0 !important;
        left: 0 !important;
        right: 0 !important;
        bottom: 0 !important;
        width: 100% !important;
        height: 100vh !important;
        height: 100dvh !important;
        background: rgba(27, 18, 64, 0.65) !important;
        backdrop-filter: blur(4px) !important;
        z-index: 999999 !important;
        align-items: center !important;
        justify-content: center !important;
        padding: 16px !important;
        box-sizing: border-box !important;
    }

    #gh-receipt-modal.gh-modal-overlay.active {
        display: flex !important;
    }

    #gh-receipt-modal .gh-receipt-box {
        background: #FFFFFF !important;
        border-radius: 18px !important;
        max-width: 480px !important;
        width: 100% !important;
        max-height: calc(100vh - 32px) !important;
        max-height: calc(100dvh - 32px) !important;
        display: flex !important;
        flex-direction: column !important;
        overflow: hidden !important;
        box-shadow: 0 24px 56px rgba(27, 18, 64, 0.28) !important;
    }

    #gh-receipt-modal .gh-receipt-top {
        background: #1B1240 !important;
        color: #FFFFFF !important;
        padding: 20px 22px !important;
        display: flex !important;
        justify-content: space-between !important;
        align-items: center !important;
        gap: 12px !important;
        flex-shrink: 0 !important;
    }

    #gh-receipt-modal .gh-receipt-brand {
        font-family: var(--gh-font-h) !important;
        font-size: 12px !important;
        font-weight: 800 !important;
        letter-spacing: 0.08em !important;
        color: #D8D2EE !important;
        text-transform: uppercase !important;
    }

    #gh-receipt-modal .gh-receipt-head-title {
        font-family: var(--gh-font-h) !important;
        font-size: 18px !important;
        font-weight: 700 !important;
        color: #FFFFFF !important;
        margin: 2px 0 0 0 !important;
    }

    #gh-receipt-modal button.gh-receipt-close {
        width: 34px !important;
        height: 34px !important;
        min-width: 34px !important;
        min-height: 34px !important;
        padding: 0 !important;
        margin: 0 !important;
        background: rgba(255, 255, 255, 0.12) !important;
        color: #FFFFFF !important;
        border: none !important;
        border-radius: 8px !important;
        font-size: 22px !important;
        line-height: 1 !important;
        cursor: pointer !important;
        box-shadow: none !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
    }

    #gh-receipt-modal .gh-receipt-body {
        padding: 20px 22px !important;
        overflow-y: auto !important;
        flex: 1 1 auto !important;
    }

    #gh-receipt-modal .gh-receipt-grid {
        display: grid !important;
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        gap: 12px !important;
        margin-bottom: 18px !important;
        padding-bottom: 16px !important;
        border-bottom: 1px dashed #D8D2EE !important;
    }

    #gh-receipt-modal .gh-rc-label {
        font-size: 10.5px !important;
        font-weight: 700 !important;
        text-transform: uppercase !important;
        letter-spacing: 0.04em !important;
        color: #6B7280 !important;
        margin-bottom: 3px !important;
    }

    #gh-receipt-modal .gh-rc-val {
        font-size: 13px !important;
        font-weight: 600 !important;
        color: #1B1240 !important;
        overflow-wrap: break-word !important;
    }

    #gh-receipt-modal .gh-rc-items {
        background: #FAF9FE !important;
        border: 1px solid #EBE7F7 !important;
        border-radius: 12px !important;
        padding: 12px 14px !important;
        margin-bottom: 14px !important;
    }

    #gh-receipt-modal .gh-rc-item-row {
        display: flex !important;
        justify-content: space-between !important;
        align-items: flex-start !important;
        gap: 12px !important;
        padding: 6px 0 !important;
        font-size: 13px !important;
        color: #1B1240 !important;
    }

    #gh-receipt-modal .gh-rc-total-row {
        display: flex !important;
        justify-content: space-between !important;
        align-items: center !important;
        padding-top: 12px !important;
        border-top: 1px solid #EBE7F7 !important;
        font-family: var(--gh-font-h) !important;
        font-size: 16px !important;
        font-weight: 700 !important;
        color: #1B1240 !important;
    }

    #gh-receipt-modal .gh-receipt-footer {
        padding: 14px 22px !important;
        background: #FAF9FE !important;
        border-top: 1px solid #EBE7F7 !important;
        display: flex !important;
        justify-content: flex-end !important;
        gap: 10px !important;
        flex-wrap: wrap !important;
        flex-shrink: 0 !important;
    }

    #gh-receipt-modal button.gh-rc-btn-secondary,
    #gh-receipt-modal a.gh-rc-btn-secondary {
        background: #FFFFFF !important;
        color: #1B1240 !important;
        border: 1px solid #D8D2EE !important;
        border-radius: 10px !important;
        padding: 9px 14px !important;
        min-height: 0 !important;
        height: auto !important;
        line-height: 1.25 !important;
        font-family: var(--gh-font-h) !important;
        font-size: 12.5px !important;
        font-weight: 600 !important;
        text-decoration: none !important;
        cursor: pointer !important;
        box-shadow: none !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        gap: 6px !important;
    }

    #gh-receipt-modal button.gh-rc-btn-primary {
        background: #632FD1 !important;
        color: #FFFFFF !important;
        border: none !important;
        border-radius: 10px !important;
        padding: 9px 16px !important;
        min-height: 0 !important;
        height: auto !important;
        line-height: 1.25 !important;
        font-family: var(--gh-font-h) !important;
        font-size: 12.5px !important;
        font-weight: 600 !important;
        cursor: pointer !important;
        box-shadow: 0 4px 12px rgba(99, 47, 209, 0.25) !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        gap: 6px !important;
    }

    /* Responsive Breakpoints */
    @media (max-width: 1024px) {
        .gh-pay-kpi-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        }
        .gh-pay-plans-grid {
            grid-template-columns: minmax(0, 1fr) !important;
        }
    }

    @media (max-width: 768px) {
        .gh-pay-desktop-table-wrap {
            display: none !important;
        }
        .gh-pay-mobile-list {
            display: flex !important;
        }
        .gh-pay-toolbar {
            flex-direction: column !important;
            align-items: stretch !important;
            gap: 12px !important;
            width: 100% !important;
        }
        .gh-pay-pills {
            width: 100% !important;
        }
        .gh-courses-search-wrap,
        .gh-pay-search-box {
            width: 100% !important;
            max-width: 100% !important;
            flex: 1 1 100% !important;
            min-width: 0 !important;
            height: 46px !important;
        }
    }

    @media (max-width: 640px) {
        .gh-pay-title {
            font-size: 22px !important;
        }
        .gh-pay-kpi-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            gap: 10px !important;
        }
        .gh-pay-kpi-card {
            padding: 14px 12px !important;
            min-height: 92px !important;
        }
        .gh-pay-kpi-num {
            font-size: 18px !important;
            margin-bottom: 6px !important;
        }
        .gh-pay-kpi-label {
            font-size: 11px !important;
        }
        .gh-pay-card {
            padding: 18px 16px !important;
        }
        .gh-pay-plan-item {
            flex-direction: column !important;
            align-items: stretch !important;
            max-width: 100% !important;
        }
        .gh-pay-plan-right {
            flex-direction: row !important;
            flex-wrap: wrap !important;
            justify-content: space-between !important;
            align-items: center !important;
            gap: 8px 10px !important;
            width: 100% !important;
            max-width: 100% !important;
            min-width: 0 !important;
            padding-top: 10px !important;
            border-top: 1px dashed #DFD9F2 !important;
        }
        .gh-pay-plan-right a.gh-pay-btn-now,
        .gh-pay-plan-right button.gh-pay-btn-now {
            flex: 1 1 100% !important;
            width: 100% !important;
            max-width: 100% !important;
            justify-content: center !important;
            text-align: center !important;
            white-space: normal !important;
        }
        #gh-receipt-modal.gh-modal-overlay {
            padding: 16px 12px calc(84px + env(safe-area-inset-bottom, 0px)) 12px !important;
        }
        #gh-receipt-modal .gh-receipt-box {
            max-height: 100% !important;
            max-height: calc(100vh - 104px) !important;
            max-height: calc(100dvh - 104px) !important;
        }
        #gh-receipt-modal .gh-receipt-grid {
            grid-template-columns: minmax(0, 1fr) !important;
            gap: 10px !important;
        }
        #gh-receipt-modal .gh-receipt-footer {
            justify-content: stretch !important;
        }
        #gh-receipt-modal .gh-receipt-footer > * {
            flex: 1 1 120px !important;
        }
    }
    </style>

    <!-- Header -->
    <div class="gh-pay-header">
        <div>
            <span class="gh-pay-eyebrow"><?php esc_html_e( 'Billing & Tuition', 'growth-hub' ); ?></span>
            <h1 class="gh-pay-title"><?php esc_html_e( 'Payments & Receipts', 'growth-hub' ); ?></h1>
            <p class="gh-pay-subtitle">
                <?php esc_html_e( 'Review completed tuition payments, pending invoices, enrolled program status, and downloadable payment receipts.', 'growth-hub' ); ?>
            </p>
        </div>
        <div class="gh-pay-header-meta">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#632FD1" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
            </svg>
            <span><?php echo esc_html( $display_name ); ?></span>
        </div>
    </div>

    <!-- 4 Dark Metric Cards (#1B1240) -->
    <div class="gh-pay-kpi-grid">
        <div class="gh-pay-kpi-card">
            <div class="gh-pay-kpi-num is-emerald"><?php echo esc_html( $default_currency . number_format( $total_paid, 2 ) ); ?></div>
            <div class="gh-pay-kpi-label"><?php esc_html_e( 'Total Paid', 'growth-hub' ); ?></div>
        </div>

        <div class="gh-pay-kpi-card">
            <div class="gh-pay-kpi-num <?php echo ( $pending_balance > 0 ) ? 'is-amber' : ''; ?>">
                <?php echo esc_html( $default_currency . number_format( $pending_balance, 2 ) ); ?>
            </div>
            <div class="gh-pay-kpi-label"><?php esc_html_e( 'Pending Balance', 'growth-hub' ); ?></div>
        </div>

        <div class="gh-pay-kpi-card">
            <div class="gh-pay-kpi-num"><?php echo esc_html( $paid_count ); ?></div>
            <div class="gh-pay-kpi-label"><?php esc_html_e( 'Completed Payments', 'growth-hub' ); ?></div>
        </div>

        <div class="gh-pay-kpi-card">
            <div class="gh-pay-kpi-num"><?php echo esc_html( $enrolled_track_count ); ?></div>
            <div class="gh-pay-kpi-label"><?php esc_html_e( 'Active Programs', 'growth-hub' ); ?></div>
        </div>
    </div>

    <?php if ( ! empty( $pending_orders ) ) :
        $first_pending = $pending_orders[0];
        foreach ( $pending_orders as $po ) {
            if ( ! empty( $po['pay_url'] ) ) {
                $first_pending = $po;
                break;
            }
        }
        ?>
        <div class="gh-pay-alert-banner">
            <div class="gh-pay-alert-left">
                <div class="gh-pay-alert-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="12" y1="8" x2="12" y2="12"></line>
                        <line x1="12" y1="16" x2="12.01" y2="16"></line>
                    </svg>
                </div>
                <div>
                    <h3 class="gh-pay-alert-title">
                        <?php
                        printf(
                            esc_html__( 'Action Required: %s (%s)', 'growth-hub' ),
                            esc_html( $first_pending['order_number'] ),
                            esc_html( $first_pending['amount_display'] )
                        );
                        ?>
                    </h3>
                    <p class="gh-pay-alert-desc">
                        <?php echo esc_html( $first_pending['title'] ); ?> &mdash; <?php esc_html_e( 'Complete checkout to keep your cohort access active.', 'growth-hub' ); ?>
                    </p>
                </div>
            </div>
            <?php if ( ! empty( $first_pending['pay_url'] ) ) : ?>
                <a href="<?php echo esc_url( $first_pending['pay_url'] ); ?>" class="gh-pay-btn-now">
                    <?php esc_html_e( 'Complete Payment', 'growth-hub' ); ?> &rarr;
                </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- Enrolled Program Tuition Breakdown -->
    <?php if ( ! empty( $course_plans ) ) : ?>
        <div class="gh-pay-card">
            <div class="gh-pay-card-head">
                <h2><?php esc_html_e( 'Enrolled Programs & Tuition Status', 'growth-hub' ); ?></h2>
                <span class="gh-pay-card-sub">
                    <?php printf( esc_html__( '%d active tracks', 'growth-hub' ), count( $course_plans ) ); ?>
                </span>
            </div>

            <div class="gh-pay-plans-grid">
                <?php foreach ( $course_plans as $plan ) : ?>
                    <div class="gh-pay-plan-item">
                        <div class="gh-pay-plan-info">
                            <span class="gh-pay-plan-cohort"><?php echo esc_html( $plan['cohort'] ); ?></span>
                            <h3 class="gh-pay-plan-title"><?php echo esc_html( $plan['title'] ); ?></h3>
                            <div class="gh-pay-plan-meta"><?php echo esc_html( $plan['meta_text'] ); ?></div>
                        </div>
                        <div class="gh-pay-plan-right">
                            <div class="gh-pay-plan-amount"><?php echo esc_html( $plan['fee_display'] ); ?></div>
                            <span class="gh-pay-badge <?php echo esc_attr( $plan['status_class'] ); ?>">
                                <?php echo esc_html( $plan['status_label'] ); ?>
                            </span>
                            <?php if ( ! empty( $plan['pay_url'] ) ) : ?>
                                <a href="<?php echo esc_url( $plan['pay_url'] ); ?>" class="gh-pay-btn-now" style="padding: 6px 12px !important; font-size: 11.5px !important;">
                                    <?php echo esc_html( ! empty( $plan['pay_label'] ) ? $plan['pay_label'] : __( 'Pay Now', 'growth-hub' ) ); ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Transaction History & Receipts -->
    <div class="gh-pay-card">
        <div class="gh-pay-card-head">
            <h2><?php esc_html_e( 'Payment History & Receipts', 'growth-hub' ); ?></h2>
            <span class="gh-pay-card-sub">
                <?php printf( esc_html__( '%d total records', 'growth-hub' ), $total_transactions ); ?>
            </span>
        </div>

        <?php if ( empty( $payments ) ) : ?>
            <div class="gh-pay-empty">
                <div class="gh-pay-empty-icon">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect>
                        <line x1="1" y1="10" x2="23" y2="10"></line>
                    </svg>
                </div>
                <h3><?php esc_html_e( 'No payment records yet', 'growth-hub' ); ?></h3>
                <p><?php esc_html_e( 'Your Paystack or WooCommerce course payments, installment receipts, and invoices will appear here automatically.', 'growth-hub' ); ?></p>
                <a href="<?php echo esc_url( home_url( '/courses/' ) ); ?>" class="gh-pay-browse-btn">
                    <?php esc_html_e( 'Explore Courses', 'growth-hub' ); ?> &rarr;
                </a>
            </div>
        <?php else : ?>
            <div class="gh-pay-toolbar">
                <div class="gh-pay-pills">
                    <button type="button" class="gh-pay-filter-btn active" data-filter="all" onclick="ghFilterPayments('all', this)">
                        <?php esc_html_e( 'All', 'growth-hub' ); ?> (<?php echo esc_html( $total_transactions ); ?>)
                    </button>
                    <button type="button" class="gh-pay-filter-btn" data-filter="paid" onclick="ghFilterPayments('paid', this)">
                        <?php esc_html_e( 'Paid', 'growth-hub' ); ?>
                    </button>
                    <button type="button" class="gh-pay-filter-btn" data-filter="pending" onclick="ghFilterPayments('pending', this)">
                        <?php esc_html_e( 'Pending', 'growth-hub' ); ?>
                    </button>
                    <button type="button" class="gh-pay-filter-btn" data-filter="other" onclick="ghFilterPayments('other', this)">
                        <?php esc_html_e( 'Failed / Cancelled', 'growth-hub' ); ?>
                    </button>
                </div>

                <div class="gh-courses-search-wrap gh-pay-search-box">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#8C82B5" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="11" cy="11" r="8"></circle>
                        <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                    </svg>
                    <input type="text" class="gh-course-search-input" id="ghPaySearchInput" placeholder="<?php esc_attr_e( 'Search order #, course or ref...', 'growth-hub' ); ?>" onkeyup="ghSearchPayments()" />
                </div>
            </div>

            <!-- Desktop Table -->
            <div class="gh-table-wrap gh-pay-desktop-table-wrap">
                <table class="gh-table" id="ghStudentPaymentsTable" style="min-width: 760px;">
                    <thead>
                        <tr>
                            <th><?php esc_html_e( 'ORDER #', 'growth-hub' ); ?></th>
                            <th><?php esc_html_e( 'COURSE / PROGRAM', 'growth-hub' ); ?></th>
                            <th><?php esc_html_e( 'DATE', 'growth-hub' ); ?></th>
                            <th><?php esc_html_e( 'METHOD & REF', 'growth-hub' ); ?></th>
                            <th><?php esc_html_e( 'AMOUNT', 'growth-hub' ); ?></th>
                            <th><?php esc_html_e( 'STATUS', 'growth-hub' ); ?></th>
                            <th style="text-align: right;"><?php esc_html_e( 'ACTION', 'growth-hub' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $payments as $tx ) :
                            $search_blob = strtolower( $tx['order_number'] . ' ' . $tx['title'] . ' ' . $tx['method'] . ' ' . $tx['reference'] );
                            ?>
                            <tr class="gh-pay-filter-item"
                                data-status="<?php echo esc_attr( $tx['status_key'] ); ?>"
                                data-search="<?php echo esc_attr( $search_blob ); ?>">
                                <td>
                                    <strong style="color: #632FD1; font-family: 'Poppins', sans-serif;">
                                        <?php echo esc_html( $tx['order_number'] ); ?>
                                    </strong>
                                </td>
                                <td>
                                    <span class="gh-pay-table-course"><?php echo esc_html( $tx['title'] ); ?></span>
                                </td>
                                <td><?php echo esc_html( $tx['date_display'] ); ?></td>
                                <td>
                                    <strong><?php echo esc_html( $tx['method'] ); ?></strong>
                                    <span class="gh-pay-method-sub"><?php echo esc_html( $tx['reference'] ); ?></span>
                                </td>
                                <td>
                                    <strong style="color: #1B1240; font-family: 'Poppins', sans-serif;">
                                        <?php echo esc_html( $tx['amount_display'] ); ?>
                                    </strong>
                                </td>
                                <td>
                                    <span class="gh-pay-badge <?php echo esc_attr( $tx['status_class'] ); ?>">
                                        <?php echo esc_html( $tx['status_label'] ); ?>
                                    </span>
                                </td>
                                <td style="text-align: right;">
                                    <div style="display: inline-flex; align-items: center; gap: 8px; justify-content: flex-end;">
                                        <?php if ( ! empty( $tx['pay_url'] ) ) : ?>
                                            <a href="<?php echo esc_url( $tx['pay_url'] ); ?>" class="gh-pay-btn-now" style="padding: 6px 11px !important; font-size: 11.5px !important;">
                                                <?php esc_html_e( 'Pay Now', 'growth-hub' ); ?>
                                            </a>
                                        <?php endif; ?>
                                        <button type="button" class="gh-pay-receipt-btn" onclick="ghOpenReceiptModal('<?php echo esc_js( $tx['id'] ); ?>')">
                                            <?php esc_html_e( 'Receipt', 'growth-hub' ); ?>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <!-- Responsive Pagination -->
            <div id="ghStudentPaymentsPagination" class="gh-pagination-wrap"></div>

            <!-- Mobile Stacked Cards -->
            <div class="gh-pay-mobile-list">
                <?php foreach ( $payments as $tx ) :
                    $search_blob = strtolower( $tx['order_number'] . ' ' . $tx['title'] . ' ' . $tx['method'] . ' ' . $tx['reference'] );
                    ?>
                    <div class="gh-pay-mobile-card gh-pay-filter-item"
                         data-status="<?php echo esc_attr( $tx['status_key'] ); ?>"
                         data-search="<?php echo esc_attr( $search_blob ); ?>">
                        <div class="gh-pay-mob-top">
                            <span class="gh-pay-mob-order"><?php echo esc_html( $tx['order_number'] ); ?></span>
                            <span class="gh-pay-badge <?php echo esc_attr( $tx['status_class'] ); ?>">
                                <?php echo esc_html( $tx['status_label'] ); ?>
                            </span>
                        </div>

                        <div class="gh-pay-mob-title"><?php echo esc_html( $tx['title'] ); ?></div>

                        <div class="gh-pay-mob-meta">
                            <div>
                                <span class="gh-pay-mob-label"><?php esc_html_e( 'Amount', 'growth-hub' ); ?></span>
                                <span class="gh-pay-mob-val"><?php echo esc_html( $tx['amount_display'] ); ?></span>
                            </div>
                            <div>
                                <span class="gh-pay-mob-label"><?php esc_html_e( 'Date', 'growth-hub' ); ?></span>
                                <span class="gh-pay-mob-val"><?php echo esc_html( $tx['date_display'] ); ?></span>
                            </div>
                            <div>
                                <span class="gh-pay-mob-label"><?php esc_html_e( 'Method', 'growth-hub' ); ?></span>
                                <span class="gh-pay-mob-val"><?php echo esc_html( $tx['method'] ); ?></span>
                            </div>
                            <div>
                                <span class="gh-pay-mob-label"><?php esc_html_e( 'Reference', 'growth-hub' ); ?></span>
                                <span class="gh-pay-mob-val"><?php echo esc_html( $tx['reference'] ); ?></span>
                            </div>
                        </div>

                        <div class="gh-pay-mob-actions">
                            <?php if ( ! empty( $tx['pay_url'] ) ) : ?>
                                <a href="<?php echo esc_url( $tx['pay_url'] ); ?>" class="gh-pay-btn-now">
                                    <?php esc_html_e( 'Pay Now', 'growth-hub' ); ?>
                                </a>
                            <?php endif; ?>
                            <button type="button" class="gh-pay-receipt-btn" onclick="ghOpenReceiptModal('<?php echo esc_js( $tx['id'] ); ?>')">
                                <?php esc_html_e( 'View Receipt', 'growth-hub' ); ?>
                            </button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div id="ghPayNoMatch" style="display: none; text-align: center; padding: 34px 16px; color: #6B7280; font-size: 13.5px;">
                <?php esc_html_e( 'No payment records match your search or selected filter.', 'growth-hub' ); ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="gh-pay-notice">
        <?php esc_html_e( 'All receipts reflect verified checkout records on The Growth Hub. Contact the Ops & Billing support team if you paid via direct bank transfer awaiting confirmation.', 'growth-hub' ); ?>
    </div>
</div>

<!-- Receipt Details Modal -->
<div class="gh-modal-overlay" id="gh-receipt-modal" onclick="if(event.target===this) ghCloseReceiptModal();">
    <div class="gh-receipt-box">
        <div class="gh-receipt-top">
            <div>
                <div class="gh-receipt-brand">THE GROWTH HUB</div>
                <h2 class="gh-receipt-head-title" id="ghRcModalTitle"><?php esc_html_e( 'Official Payment Receipt', 'growth-hub' ); ?></h2>
            </div>
            <button type="button" class="gh-receipt-close" onclick="ghCloseReceiptModal()" aria-label="<?php esc_attr_e( 'Close modal', 'growth-hub' ); ?>">&times;</button>
        </div>

        <div class="gh-receipt-body">
            <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; margin-bottom: 16px;">
                <span id="ghRcOrderNum" style="font-family:'Poppins',sans-serif; font-size:15px; font-weight:700; color:#632FD1;"></span>
                <span id="ghRcStatusBadge" class="gh-pay-badge"></span>
            </div>

            <div class="gh-receipt-grid">
                <div>
                    <div class="gh-rc-label"><?php esc_html_e( 'Student', 'growth-hub' ); ?></div>
                    <div class="gh-rc-val" id="ghRcStudent"></div>
                </div>
                <div>
                    <div class="gh-rc-label"><?php esc_html_e( 'Date', 'growth-hub' ); ?></div>
                    <div class="gh-rc-val" id="ghRcDate"></div>
                </div>
                <div>
                    <div class="gh-rc-label"><?php esc_html_e( 'Payment Method', 'growth-hub' ); ?></div>
                    <div class="gh-rc-val" id="ghRcMethod"></div>
                </div>
                <div>
                    <div class="gh-rc-label"><?php esc_html_e( 'Reference', 'growth-hub' ); ?></div>
                    <div class="gh-rc-val" id="ghRcRef"></div>
                </div>
            </div>

            <div class="gh-rc-items">
                <div class="gh-rc-label" style="margin-bottom: 6px;"><?php esc_html_e( 'Itemized Program Charges', 'growth-hub' ); ?></div>
                <div id="ghRcItemsList"></div>
                <div class="gh-rc-total-row">
                    <span><?php esc_html_e( 'Total', 'growth-hub' ); ?></span>
                    <span id="ghRcTotal" style="color: #632FD1;"></span>
                </div>
            </div>
        </div>

        <div class="gh-receipt-footer">
            <a href="#" id="ghRcStoreLink" class="gh-rc-btn-secondary" style="display: none;">
                <?php esc_html_e( 'Store Order', 'growth-hub' ); ?>
            </a>
            <button type="button" class="gh-rc-btn-secondary" onclick="ghCloseReceiptModal()">
                <?php esc_html_e( 'Close', 'growth-hub' ); ?>
            </button>
            <button type="button" class="gh-rc-btn-primary" onclick="ghPrintReceiptModal()">
                <?php esc_html_e( 'Print / Save PDF', 'growth-hub' ); ?>
            </button>
        </div>
    </div>
</div>

<script>
var ghPaymentsReceipts = <?php echo wp_json_encode( $receipts_lookup ); ?>;
var ghPayCurrentFilter = 'all';
var ghActiveReceiptId  = '';

function ghFilterPayments(statusKey, btn) {
    ghPayCurrentFilter = statusKey;
    document.querySelectorAll('.gh-pay-filter-btn').forEach(function(b) {
        b.classList.remove('active');
    });
    if (btn) {
        btn.classList.add('active');
    }
    ghApplyPaymentsFilter();
}

function ghSearchPayments() {
    ghApplyPaymentsFilter();
}

function ghApplyPaymentsFilter() {
    var searchEl = document.getElementById('ghPaySearchInput');
    var query    = searchEl ? searchEl.value.toLowerCase().trim() : '';
    var items    = document.querySelectorAll('.gh-pay-filter-item');
    var visibleCount = 0;
    var seenDesktop  = 0;

    items.forEach(function(el) {
        var st   = el.getAttribute('data-status') || '';
        var text = el.getAttribute('data-search') || '';
        var matchesFilter = (ghPayCurrentFilter === 'all') || (st === ghPayCurrentFilter);
        var matchesQuery  = (query === '') || (text.indexOf(query) !== -1);

        if (matchesFilter && matchesQuery) {
            el.setAttribute('data-filter-hidden', 'false');
            el.style.removeProperty('display');
            if (el.tagName === 'TR') {
                seenDesktop++;
            } else {
                visibleCount++;
            }
        } else {
            el.setAttribute('data-filter-hidden', 'true');
            el.style.setProperty('display', 'none', 'important');
        }
    });

    var noMatch = document.getElementById('ghPayNoMatch');
    if (noMatch) {
        var anyVisible = (seenDesktop > 0) || (visibleCount > 0);
        noMatch.style.display = anyVisible ? 'none' : 'block';
    }

    if (window.ghStudentPaymentsPaginationObj) {
        window.ghStudentPaymentsPaginationObj.refresh();
    }
}

function ghOpenReceiptModal(id) {
    var rec = ghPaymentsReceipts ? ghPaymentsReceipts[id] : null;
    if (!rec) return;
    ghActiveReceiptId = id;

    document.getElementById('ghRcOrderNum').textContent = rec.order_number;
    document.getElementById('ghRcStudent').textContent  = rec.student_email ? (rec.student_name + ' (' + rec.student_email + ')') : rec.student_name;
    document.getElementById('ghRcDate').textContent     = rec.date_full || rec.date_display;
    document.getElementById('ghRcMethod').textContent   = rec.method;
    document.getElementById('ghRcRef').textContent      = rec.reference;
    document.getElementById('ghRcTotal').textContent    = rec.amount_display;

    var badge = document.getElementById('ghRcStatusBadge');
    badge.className = 'gh-pay-badge ' + rec.status_class;
    badge.textContent = rec.status_label;

    var listEl = document.getElementById('ghRcItemsList');
    listEl.innerHTML = '';
    if (Array.isArray(rec.items)) {
        rec.items.forEach(function(it) {
            var row = document.createElement('div');
            row.className = 'gh-rc-item-row';
            var left = document.createElement('span');
            left.textContent = it.name + (it.qty > 1 ? ' × ' + it.qty : '');
            var right = document.createElement('strong');
            right.textContent = it.formatted;
            row.appendChild(left);
            row.appendChild(right);
            listEl.appendChild(row);
        });
    }

    var storeLink = document.getElementById('ghRcStoreLink');
    if (storeLink) {
        if (rec.view_url) {
            storeLink.href = rec.view_url;
            storeLink.style.display = 'inline-flex';
        } else {
            storeLink.style.display = 'none';
        }
    }

    var modal = document.getElementById('gh-receipt-modal');
    if (modal) {
        modal.classList.add('active');
        modal.style.setProperty('display', 'flex', 'important');
    }
}

function ghCloseReceiptModal() {
    var modal = document.getElementById('gh-receipt-modal');
    if (modal) {
        modal.classList.remove('active');
        modal.style.setProperty('display', 'none', 'important');
    }
}

function ghEscapeReceiptHtml(str) {
    return String(str || '').replace(/[&<>"']/g, function(ch) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch];
    });
}

function ghPrintReceiptModal() {
    var rec = ghPaymentsReceipts ? ghPaymentsReceipts[ghActiveReceiptId] : null;
    if (!rec) return;

    var itemsHtml = '';
    if (Array.isArray(rec.items)) {
        rec.items.forEach(function(it) {
            itemsHtml += '<tr><td style="padding:10px 0;border-bottom:1px solid #EBE7F7;">' + ghEscapeReceiptHtml(it.name) + '</td><td style="padding:10px 0;border-bottom:1px solid #EBE7F7;text-align:right;font-weight:700;">' + ghEscapeReceiptHtml(it.formatted) + '</td></tr>';
        });
    }

    var win = window.open('', '_blank', 'width=720,height=820');
    if (!win) {
        window.print();
        return;
    }
    win.document.write(
        '<!doctype html><html><head><title>Receipt ' + ghEscapeReceiptHtml(rec.order_number) + '</title>' +
        '<style>body{font-family:Arial,sans-serif;color:#1B1240;margin:40px;background:#fff;}' +
        '.box{max-width:600px;margin:0 auto;border:1px solid #EBE7F7;border-radius:14px;overflow:hidden;}' +
        '.top{background:#1B1240;color:#fff;padding:24px 28px;display:flex;justify-content:space-between;align-items:center;}' +
        '.body{padding:28px;}.grid{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:22px;}' +
        '.lbl{font-size:11px;color:#6B7280;text-transform:uppercase;font-weight:700;margin-bottom:3px;}' +
        '.val{font-size:14px;font-weight:600;}table{width:100%;border-collapse:collapse;margin-top:8px;}' +
        '</style></head><body><div class="box">' +
        '<div class="top"><div><div style="font-size:11px;letter-spacing:1.5px;color:#D8D2EE;">THE GROWTH HUB</div>' +
        '<h2 style="margin:4px 0 0;font-size:20px;">Payment Receipt ' + ghEscapeReceiptHtml(rec.order_number) + '</h2></div>' +
        '<span style="background:#fff;color:#1B1240;padding:5px 12px;border-radius:99px;font-size:12px;font-weight:700;">' + ghEscapeReceiptHtml(rec.status_label) + '</span></div>' +
        '<div class="body"><div class="grid">' +
        '<div><div class="lbl">Student</div><div class="val">' + ghEscapeReceiptHtml(rec.student_name) + '</div></div>' +
        '<div><div class="lbl">Date</div><div class="val">' + ghEscapeReceiptHtml(rec.date_full || rec.date_display) + '</div></div>' +
        '<div><div class="lbl">Method</div><div class="val">' + ghEscapeReceiptHtml(rec.method) + '</div></div>' +
        '<div><div class="lbl">Reference</div><div class="val">' + ghEscapeReceiptHtml(rec.reference) + '</div></div>' +
        '</div><table>' + itemsHtml +
        '<tr><td style="padding:14px 0 0;font-weight:700;font-size:16px;">Total</td><td style="padding:14px 0 0;text-align:right;font-weight:700;font-size:18px;color:#632FD1;">' + ghEscapeReceiptHtml(rec.amount_display) + '</td></tr>' +
        '</table></div></div><script>window.onload=function(){window.print();};<\/script></body></html>'
    );
    win.document.close();
}

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        var modal = document.getElementById('gh-receipt-modal');
        if (modal && modal.classList.contains('active')) {
            ghCloseReceiptModal();
        }
    }
});
</script>


<style>
/* Universal Responsive Table Pagination */
.gh-pagination-wrap {
    display: flex !important;
    justify-content: flex-end !important;
    align-items: center !important;
    padding: 16px 20px !important;
    border-top: 1px solid #ECE8F7 !important;
    background: #FFFFFF !important;
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif !important;
}
.gh-pagination-desktop {
    display: flex !important;
    align-items: center !important;
    gap: 8px !important;
}
.gh-pagination-mobile {
    display: none !important;
    align-items: center !important;
    justify-content: space-between !important;
    width: 100% !important;
}
.gh-pg-numbers {
    display: flex !important;
    align-items: center !important;
    gap: 6px !important;
}
.gh-pg-btn {
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    padding: 6px 14px !important;
    font-size: 13px !important;
    font-weight: 500 !important;
    color: #4B5563 !important;
    background: #FFFFFF !important;
    border: 1px solid #D1D5DB !important;
    border-radius: 6px !important;
    cursor: pointer !important;
    transition: all 0.15s ease !important;
    user-select: none !important;
    line-height: 1.4 !important;
}
.gh-pg-btn:hover:not(:disabled) {
    background: #F9FAFB !important;
    border-color: #9CA3AF !important;
    color: #111827 !important;
}
.gh-pg-btn:disabled {
    color: #9CA3AF !important;
    background: #F9FAFB !important;
    border-color: #E5E7EB !important;
    cursor: not-allowed !important;
    opacity: 0.8 !important;
}
.gh-pg-num {
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    min-width: 34px !important;
    height: 34px !important;
    padding: 0 8px !important;
    font-size: 13px !important;
    font-weight: 500 !important;
    color: #374151 !important;
    background: #FFFFFF !important;
    border: 1px solid #D1D5DB !important;
    border-radius: 6px !important;
    cursor: pointer !important;
    transition: all 0.15s ease !important;
    user-select: none !important;
}
.gh-pg-num:hover:not(.active) {
    background: #F3F4F6 !important;
    border-color: #9CA3AF !important;
}
.gh-pg-num.active {
    background: #2563EB !important;
    border-color: #2563EB !important;
    color: #FFFFFF !important;
    font-weight: 600 !important;
}
.gh-pg-ellipsis {
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    min-width: 24px !important;
    height: 34px !important;
    color: #6B7280 !important;
    font-size: 13px !important;
    user-select: none !important;
}
.gh-pg-mobile-text {
    font-size: 13.5px !important;
    font-weight: 600 !important;
    color: #374151 !important;
}
@media (max-width: 640px) {
    .gh-pagination-desktop {
        display: none !important;
    }
    .gh-pagination-mobile {
        display: flex !important;
    }
}
</style>

<script>

function ghInitTablePagination(options) {
    var table = document.getElementById(options.tableId);
    var container = document.getElementById(options.containerId);
    if (!table || !container) return null;

    var pageSize = options.pageSize || 10;
    var currentPage = 1;
    var rows = Array.from(table.querySelectorAll(options.rowSelector || 'tbody tr'));

    function render() {
        var visibleRows = rows.filter(function(row) {
            if (row.querySelector('td[colspan]')) return false;
            return row.getAttribute('data-filter-hidden') !== 'true';
        });

        var totalRows = visibleRows.length;
        var totalPages = Math.max(1, Math.ceil(totalRows / pageSize));
        if (currentPage > totalPages) currentPage = totalPages;
        if (currentPage < 1) currentPage = 1;

        var startIndex = (currentPage - 1) * pageSize;
        var endIndex = startIndex + pageSize;

        visibleRows.forEach(function(row, idx) {
            if (idx >= startIndex && idx < endIndex) {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        });

        rows.forEach(function(row) {
            if (visibleRows.indexOf(row) === -1 && !row.querySelector('td[colspan]')) {
                row.style.display = 'none';
            }
        });

        if (totalRows === 0) {
            container.style.display = 'none';
            return;
        } else {
            container.style.display = 'flex';
        }

        var numbersHtml = '';
        var pagesToShow = [];

        if (totalPages <= 7) {
            for (var p = 1; p <= totalPages; p++) pagesToShow.push(p);
        } else {
            if (currentPage <= 4) {
                for (var p = 1; p <= 5; p++) pagesToShow.push(p);
                pagesToShow.push('...');
                pagesToShow.push(totalPages);
            } else if (currentPage >= totalPages - 3) {
                pagesToShow.push(1);
                pagesToShow.push('...');
                for (var p = totalPages - 4; p <= totalPages; p++) pagesToShow.push(p);
            } else {
                pagesToShow.push(1);
                pagesToShow.push('...');
                for (var p = currentPage - 2; p <= currentPage + 2; p++) pagesToShow.push(p);
                pagesToShow.push('...');
                pagesToShow.push(totalPages);
            }
        }

        pagesToShow.forEach(function(item) {
            if (item === '...') {
                numbersHtml += '<span class="gh-pg-ellipsis">...</span>';
            } else {
                var isActive = (item === currentPage) ? ' active' : '';
                numbersHtml += '<button type="button" class="gh-pg-num' + isActive + '" data-page="' + item + '">' + item + '</button>';
            }
        });

        var isPrevDisabled = (currentPage === 1) ? ' disabled' : '';
        var isNextDisabled = (currentPage === totalPages) ? ' disabled' : '';

        var html = 
            '<div class="gh-pagination-desktop">' +
                '<button type="button" class="gh-pg-btn gh-pg-prev"' + isPrevDisabled + '>Previous</button>' +
                '<div class="gh-pg-numbers">' + numbersHtml + '</div>' +
                '<button type="button" class="gh-pg-btn gh-pg-next"' + isNextDisabled + '>Next</button>' +
            '</div>' +
            '<div class="gh-pagination-mobile">' +
                '<button type="button" class="gh-pg-btn gh-pg-prev"' + isPrevDisabled + '>Previous</button>' +
                '<span class="gh-pg-mobile-text">Page ' + currentPage + ' of ' + totalPages + '</span>' +
                '<button type="button" class="gh-pg-btn gh-pg-next"' + isNextDisabled + '>Next</button>' +
            '</div>';

        container.innerHTML = html;

        container.querySelectorAll('.gh-pg-prev').forEach(function(btn) {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                if (currentPage > 1) {
                    currentPage--;
                    render();
                }
            });
        });
        container.querySelectorAll('.gh-pg-next').forEach(function(btn) {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                if (currentPage < totalPages) {
                    currentPage++;
                    render();
                }
            });
        });
        container.querySelectorAll('.gh-pg-num').forEach(function(btn) {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                var p = parseInt(this.getAttribute('data-page'), 10);
                if (p && p !== currentPage) {
                    currentPage = p;
                    render();
                }
            });
        });
    }

    render();

    return {
        refresh: function() {
            currentPage = 1;
            render();
        },
        setPage: function(p) {
            currentPage = p;
            render();
        }
    };
}

document.addEventListener('DOMContentLoaded', function() {
    window.ghStudentPaymentsPaginationObj = ghInitTablePagination({
        tableId: 'ghStudentPaymentsTable',
        rowSelector: '.gh-pay-filter-item',
        containerId: 'ghStudentPaymentsPagination',
        pageSize: 10
    });
});
</script>
