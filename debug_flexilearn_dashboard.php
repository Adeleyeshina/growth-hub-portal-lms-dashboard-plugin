<?php
/**
 * Growth Hub - FlexiLearn & Dashboard Diagnostic Snippet
 * 
 * Paste this snippet into WPCode (set to "Run Everywhere" or "Admin Only")
 * to immediately diagnose:
 * 1. Why the purchasing student account sees a blank screen
 * 2. Order #27257 payment status, items, and FlexiLearn metadata
 * 3. User roles, enrolled courses, and _gh_fl_* meta
 * 4. FlexiLearn learners table detection test
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_action( 'wp_footer', 'gh_run_flexilearn_diagnostics', 999 );
add_action( 'admin_footer', 'gh_run_flexilearn_diagnostics', 999 );

function gh_run_flexilearn_diagnostics() {
    // Only display for logged-in administrators or when ?gh_debug=1 is appended to URL
    if ( ! current_user_can( 'manage_options' ) && ! isset( $_GET['gh_debug'] ) ) {
        return;
    }

    global $wpdb;
    ?>
    <div style="background:#1B1240; color:#fff; padding:24px; margin:30px 20px; border-radius:14px; font-family:monospace; font-size:13px; line-height:1.6; z-index:999999; position:relative; box-shadow:0 8px 30px rgba(0,0,0,0.5);">
        <h2 style="color:#34D399; margin:0 0 16px 0; font-size:18px;">🔍 Growth Hub FlexiLearn &amp; Dashboard Diagnostic Report</h2>
        
        <?php
        // 1. Current Logged-in User
        $curr_user = wp_get_current_user();
        echo '<div style="margin-bottom:14px;"><strong>Current User:</strong> #' . $curr_user->ID . ' (' . esc_html( $curr_user->user_login ) . ') | Roles: ' . implode( ', ', (array) $curr_user->roles ) . '</div>';

        // 2. Inspect Latest Order (#27257 or most recent)
        $latest_order_id = 27257;
        $order = function_exists( 'wc_get_order' ) ? wc_get_order( $latest_order_id ) : null;
        if ( ! $order && function_exists( 'wc_get_orders' ) ) {
            $recent_orders = wc_get_orders( array( 'limit' => 1, 'orderby' => 'date', 'order' => 'DESC' ) );
            if ( ! empty( $recent_orders ) ) {
                $order = $recent_orders[0];
                $latest_order_id = $order->get_id();
            }
        }

        echo '<div style="background:rgba(255,255,255,0.06); padding:12px; border-radius:8px; margin-bottom:14px;">';
        echo '<h3 style="color:#FCD34D; margin:0 0 8px 0; font-size:15px;">📦 Order Details: #' . esc_html( $latest_order_id ) . '</h3>';
        if ( $order ) {
            $customer_id = $order->get_user_id();
            echo 'Status: <span style="color:#34D399;">' . esc_html( $order->get_status() ) . '</span><br>';
            echo 'Customer User ID: <strong>#' . esc_html( $customer_id ) . '</strong> (' . esc_html( $order->get_billing_email() ) . ')<br>';
            echo 'Total: ' . wc_price( $order->get_total() ) . '<br>';
            
            echo '<strong>Line Items:</strong><br>';
            foreach ( $order->get_items() as $item ) {
                echo '&bull; Item: ' . esc_html( $item->get_name() ) . ' | Total: ' . wc_price( $item->get_total() ) . '<br>';
                echo '&nbsp;&nbsp;&nbsp;Meta _gh_flexilearn_payment: ' . esc_html( $item->get_meta( '_gh_flexilearn_payment' ) ?: 'NOT SET' ) . '<br>';
                echo '&nbsp;&nbsp;&nbsp;Meta _gh_course_id: ' . esc_html( $item->get_meta( '_gh_course_id' ) ?: 'NOT SET' ) . '<br>';
                echo '&nbsp;&nbsp;&nbsp;Meta _gh_weeks_amount: ' . esc_html( $item->get_meta( '_gh_weeks_amount' ) ?: 'NOT SET' ) . '<br>';
                echo '&nbsp;&nbsp;&nbsp;Meta _gh_registration_fee_amt: ' . esc_html( $item->get_meta( '_gh_registration_fee_amt' ) ?: 'NOT SET' ) . '<br>';
            }

            // Check Customer Account Meta
            if ( $customer_id ) {
                $c_user = get_userdata( $customer_id );
                echo '<br><h4 style="color:#A78BFA; margin:6px 0;">👤 Customer Account (#' . $customer_id . '):</h4>';
                echo 'Roles: ' . implode( ', ', (array) $c_user->roles ) . '<br>';
                
                // Find all FlexiLearn usermeta for this customer
                $fl_metas = $wpdb->get_results( $wpdb->prepare(
                    "SELECT meta_key, meta_value FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key LIKE %s",
                    $customer_id,
                    '_gh_fl_%'
                ) );
                echo '<strong>FlexiLearn User Meta:</strong><br>';
                if ( empty( $fl_metas ) ) {
                    echo '<span style="color:#F87171;">⚠️ No _gh_fl_* user meta found on user #' . $customer_id . '! (gh_record_flexilearn_payment did not write meta or order did not have meta)</span><br>';
                } else {
                    foreach ( $fl_metas as $fm ) {
                        echo '&bull; ' . esc_html( $fm->meta_key ) . ' = ' . esc_html( $fm->meta_value ) . '<br>';
                    }
                }
            }
        } else {
            echo '<span style="color:#F87171;">Order #' . esc_html( $latest_order_id ) . ' not found.</span>';
        }
        echo '</div>';

        // 3. Test Tutor LMS get_enrolled_courses_by_user() on the customer
        $test_target_user = ( isset( $customer_id ) && $customer_id ) ? $customer_id : $curr_user->ID;
        echo '<div style="background:rgba(255,255,255,0.06); padding:12px; border-radius:8px; margin-bottom:14px;">';
        echo '<h3 style="color:#FCD34D; margin:0 0 8px 0; font-size:15px;">🎓 Tutor LMS Enrolled Courses Test for User #' . $test_target_user . '</h3>';
        
        if ( function_exists( 'tutor_utils' ) ) {
            $enrolled_raw = tutor_utils()->get_enrolled_courses_by_user( $test_target_user );
            echo 'Type of tutor_utils()->get_enrolled_courses_by_user(): <strong>' . ( is_object( $enrolled_raw ) ? get_class( $enrolled_raw ) : gettype( $enrolled_raw ) ) . '</strong><br>';
            
            if ( $enrolled_raw instanceof WP_Query ) {
                echo '<span style="color:#F87171; font-weight:bold;">⚠️ CRITICAL: tutor_utils()->get_enrolled_courses_by_user() returned a WP_Query object!</span><br>';
                echo 'Attempting $enrolled_raw[0] directly in PHP causes: <code>Fatal error: Cannot use object of type WP_Query as array</code><br>';
                echo 'Found ' . count( $enrolled_raw->posts ) . ' enrolled course(s) in $enrolled_raw->posts.<br>';
                foreach ( $enrolled_raw->posts as $p ) {
                    echo '&bull; Course ID: ' . $p->ID . ' | Title: ' . esc_html( $p->post_title ) . '<br>';
                }
            } elseif ( is_array( $enrolled_raw ) ) {
                echo 'Found ' . count( $enrolled_raw ) . ' item(s) in array.<br>';
            } else {
                echo 'Result is empty or false.<br>';
            }

            // Test Role Title call
            echo '<br><strong>Testing GH_Portal_Roles::get_role_badge_title(' . $test_target_user . '):</strong> ';
            if ( class_exists( 'GH_Portal_Roles' ) ) {
                try {
                    $badge = GH_Portal_Roles::get_role_badge_title( $test_target_user );
                    echo '<span style="color:#34D399;">' . esc_html( $badge ) . '</span>';
                } catch ( Throwable $t ) {
                    echo '<span style="color:#F87171;">FATAL CAUGHT: ' . esc_html( $t->getMessage() ) . '</span>';
                }
            } else {
                echo 'GH_Portal_Roles class not loaded.';
            }
        } else {
            echo 'tutor_utils() not found.';
        }
        echo '</div>';

        // 4. FlexiLearn Learners Table Query Check
        echo '<div style="background:rgba(255,255,255,0.06); padding:12px; border-radius:8px;">';
        echo '<h3 style="color:#FCD34D; margin:0 0 8px 0; font-size:15px;">👥 FlexiLearn Active Learners in Database</h3>';
        $fl_learners = $wpdb->get_results(
            "SELECT um.user_id, um.meta_key, um.meta_value, u.display_name, u.user_email
             FROM {$wpdb->usermeta} um
             INNER JOIN {$wpdb->users} u ON um.user_id = u.ID
             WHERE um.meta_key LIKE '_gh_fl_weeks_paid_%' AND CAST(um.meta_value AS UNSIGNED) > 0"
        );
        if ( empty( $fl_learners ) ) {
            echo '<span style="color:#F87171;">No users with meta_key LIKE "_gh_fl_weeks_paid_%" found in wp_usermeta.</span><br>';
            echo 'This means the payment completion hook in flexilearn-payment.php did not update _gh_fl_weeks_paid_* when Order #' . esc_html( $latest_order_id ) . ' completed.';
        } else {
            echo '<span style="color:#34D399;">Found ' . count( $fl_learners ) . ' active FlexiLearn learner records:</span><br>';
            foreach ( $fl_learners as $fl ) {
                $cid = str_replace( '_gh_fl_weeks_paid_', '', $fl->meta_key );
                echo '&bull; User #' . $fl->user_id . ' (' . esc_html( $fl->display_name ) . ' / ' . esc_html( $fl->user_email ) . ') | Course #' . $cid . ' | Weeks Paid: ' . esc_html( $fl->meta_value ) . '<br>';
            }
        }
        echo '</div>';
        ?>
    </div>
    <?php
}
