<?php
/**
 * Snippet Name: Growth Hub - Student Payments & Receipts Test Snippet
 * Description: Standalone WPCode test snippet for the Student Payments, Tuition Status, Pending Invoice Banner, and Official Receipt Modal.
 * Shortcode: [growth_hub_test_page] or [growth_hub_student_payments]
 * Author: Adeleye Shina
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_shortcode( 'growth_hub_test_page', 'gh_render_standalone_student_payments_test' );
add_shortcode( 'growth_hub_student_payments', 'gh_render_standalone_student_payments_test' );
add_shortcode( 'growth_hub_payments', 'gh_render_standalone_student_payments_test' );
add_shortcode( 'growth_hub_student_checkin', 'gh_render_standalone_student_payments_test' );
add_shortcode( 'growth_hub_student_talent', 'gh_render_standalone_student_payments_test' );
add_shortcode( 'growth_hub_student_certs', 'gh_render_standalone_student_payments_test' );
add_shortcode( 'growth_hub_student_assignments', 'gh_render_standalone_student_payments_test' );
add_shortcode( 'growth_hub_student_courses', 'gh_render_standalone_student_payments_test' );
add_shortcode( 'growth_hub_student_dashboard', 'gh_render_standalone_student_payments_test' );

function gh_render_standalone_student_payments_test( $atts = array() ) {
    $current_user = wp_get_current_user();
    $display_name = $current_user->exists() ? ( $current_user->display_name ? $current_user->display_name : $current_user->user_login ) : 'Adeleye Shina';
    $user_email   = $current_user->exists() && $current_user->user_email ? $current_user->user_email : 'student@thegrowthhub.africa';
    $role_label   = 'Student · Tech Academy';

    $currency   = '₦';
    $total_paid = 235000.00;
    $pending_due = 45000.00;
    $paid_count = 2;

    $course_plans = array(
        array(
            'title'        => '6 Months Data Analytics Course',
            'cohort'       => 'DATA ANALYTICS · COHORT 3',
            'fee_display'  => '₦150,000.00',
            'status_label' => 'Paid in Full',
            'status_class' => 'gh-pay-badge-paid',
            'meta_text'    => 'Verified on Oct 14, 2026',
            'pay_url'      => '',
        ),
        array(
            'title'        => 'WordPress from zero to hero',
            'cohort'       => 'WORDPRESS TRACK · COHORT 4',
            'fee_display'  => '₦45,000.00 due',
            'status_label' => 'Payment Pending',
            'status_class' => 'gh-pay-badge-pending',
            'meta_text'    => '₦85,000.00 paid · Installment 2 awaiting checkout',
            'pay_url'      => '#pay-demo-2049',
        ),
    );

    $payments = array(
        array(
            'id'             => 'demo_2049',
            'order_number'   => '#GH-2049',
            'title'          => 'WordPress from zero to hero (Installment 2)',
            'date_display'   => 'Nov 09, 2026',
            'date_full'      => 'Nov 09, 2026 · 2:15 PM',
            'method'         => 'Paystack Checkout',
            'reference'      => 'PSK-INV-204902',
            'amount_display' => '₦45,000.00',
            'status_key'     => 'pending',
            'status_label'   => 'Pending',
            'status_class'   => 'gh-pay-badge-pending',
            'is_pending'     => true,
            'student_name'   => $display_name,
            'student_email'  => $user_email,
            'items'          => array(
                array(
                    'name'      => 'WordPress from zero to hero — Final Tuition Installment',
                    'qty'       => 1,
                    'formatted' => '₦45,000.00',
                ),
            ),
        ),
        array(
            'id'             => 'demo_1984',
            'order_number'   => '#GH-1984',
            'title'          => '6 Months Data Analytics Course',
            'date_display'   => 'Oct 14, 2026',
            'date_full'      => 'Oct 14, 2026 · 10:42 AM',
            'method'         => 'Paystack Card',
            'reference'      => 'PSK_98f2a71c04',
            'amount_display' => '₦150,000.00',
            'status_key'     => 'paid',
            'status_label'   => 'Paid',
            'status_class'   => 'gh-pay-badge-paid',
            'is_pending'     => false,
            'student_name'   => $display_name,
            'student_email'  => $user_email,
            'items'          => array(
                array(
                    'name'      => '6 Months Data Analytics Course (Full Cohort Access)',
                    'qty'       => 1,
                    'formatted' => '₦150,000.00',
                ),
            ),
        ),
        array(
            'id'             => 'demo_1842',
            'order_number'   => '#GH-1842',
            'title'          => 'WordPress from zero to hero (Installment 1)',
            'date_display'   => 'Sep 28, 2026',
            'date_full'      => 'Sep 28, 2026 · 4:08 PM',
            'method'         => 'Bank Transfer (Paystack)',
            'reference'      => 'TRF-GH-184209',
            'amount_display' => '₦85,000.00',
            'status_key'     => 'paid',
            'status_label'   => 'Paid',
            'status_class'   => 'gh-pay-badge-paid',
            'is_pending'     => false,
            'student_name'   => $display_name,
            'student_email'  => $user_email,
            'items'          => array(
                array(
                    'name'      => 'WordPress from zero to hero — First Installment Deposit',
                    'qty'       => 1,
                    'formatted' => '₦85,000.00',
                ),
            ),
        ),
        array(
            'id'             => 'demo_1790',
            'order_number'   => '#GH-1790',
            'title'          => 'WordPress from zero to hero (Initial Attempt)',
            'date_display'   => 'Sep 27, 2026',
            'date_full'      => 'Sep 27, 2026 · 9:51 PM',
            'method'         => 'Paystack Card',
            'reference'      => 'PSK_ERR_1790',
            'amount_display' => '₦85,000.00',
            'status_key'     => 'other',
            'status_label'   => 'Failed',
            'status_class'   => 'gh-pay-badge-failed',
            'is_pending'     => false,
            'student_name'   => $display_name,
            'student_email'  => $user_email,
            'items'          => array(
                array(
                    'name'      => 'WordPress from zero to hero — Declined Card Attempt',
                    'qty'       => 1,
                    'formatted' => '₦85,000.00',
                ),
            ),
        ),
    );

    $receipts_lookup = array();
    foreach ( $payments as $p ) {
        $receipts_lookup[ $p['id'] ] = $p;
    }

    ob_start();
    ?>
    <style>
    @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&family=Lato:wght@400;500;600;700&display=swap');

    .gh-portal-wrapper {
        --gh-primary: #632FD1;
        --gh-dark: #1B1240;
        --gh-border: #EBE7F7;
        --gh-bg-light: #F8F7FD;
        --gh-text-main: #1B1240;
        --gh-muted: #6B7280;
        --gh-tint: #D8D2EE;
        --gh-font-h: 'Poppins', sans-serif;
        --gh-font-b: 'Lato', sans-serif;

        width: 100vw !important;
        position: relative !important;
        left: 50% !important;
        right: 50% !important;
        margin-left: -50vw !important;
        margin-right: -50vw !important;
        max-width: 100vw !important;
        min-height: 100vh !important;
        height: auto !important;
        box-sizing: border-box !important;
        font-family: var(--gh-font-b) !important;
        color: var(--gh-text-main) !important;
        background-color: #F8F7FD !important;
        overflow-x: hidden !important;
    }

    .gh-portal-wrapper *, .gh-portal-wrapper *::before, .gh-portal-wrapper *::after {
        box-sizing: border-box !important;
    }

    .gh-mobile-bar {
        display: none;
        height: 60px;
        background: #FFFFFF;
        border-bottom: 1px solid var(--gh-border);
        padding: 0 20px;
        align-items: center;
        justify-content: space-between;
    }
    .gh-mobile-bar-brand {
        font-family: var(--gh-font-h);
        font-weight: 800;
        font-size: 16px;
        letter-spacing: 0.08em;
        color: var(--gh-primary);
        text-decoration: none;
    }
    .gh-hamburger {
        background: none !important;
        border: none !important;
        padding: 4px !important;
        min-height: 0 !important;
        font-size: 24px !important;
        color: var(--gh-dark) !important;
        cursor: pointer !important;
        box-shadow: none !important;
    }

    .gh-dash-grid {
        display: grid !important;
        grid-template-columns: 280px minmax(0, 1fr) !important;
        width: 100% !important;
        max-width: 100% !important;
        min-height: 100vh !important;
    }

    .gh-sidebar {
        background: #FFFFFF !important;
        border-right: 1px solid var(--gh-border) !important;
        padding: 28px 20px !important;
        display: flex !important;
        flex-direction: column !important;
        gap: 24px !important;
        width: 280px !important;
        min-width: 280px !important;
        position: relative !important;
    }
    .gh-sidebar-close {
        display: none;
    }
    .gh-brand {
        font-family: var(--gh-font-h) !important;
        font-weight: 800 !important;
        font-size: 18px !important;
        letter-spacing: 0.08em !important;
        color: var(--gh-primary) !important;
        text-decoration: none !important;
        padding: 0 12px !important;
        display: block !important;
    }
    .gh-user-badge {
        background: #F4F1FB !important;
        border-radius: 12px !important;
        padding: 14px !important;
        margin: 0 8px !important;
    }
    .gh-user-name {
        font-family: var(--gh-font-h) !important;
        font-size: 13px !important;
        font-weight: 700 !important;
        color: #1B1240 !important;
    }
    .gh-user-role {
        font-size: 11.5px !important;
        color: #6B7280 !important;
        margin-top: 2px !important;
    }
    .gh-nav-list {
        list-style: none !important;
        padding: 0 !important;
        margin: 0 !important;
        display: flex !important;
        flex-direction: column !important;
        gap: 4px !important;
    }
    .gh-nav-item a {
        display: block !important;
        padding: 11px 16px !important;
        border-radius: 10px !important;
        font-family: var(--gh-font-b) !important;
        font-size: 14px !important;
        font-weight: 600 !important;
        color: #4B5563 !important;
        text-decoration: none !important;
    }
    .gh-nav-item.active a {
        background: #632FD1 !important;
        color: #FFFFFF !important;
    }

    .gh-main-area {
        padding: 36px 40px 60px !important;
        min-width: 0 !important;
        width: 100% !important;
    }

    /* Student Payments Styles */
    .gh-student-payments-canvas {
        width: 100% !important;
        max-width: 1140px !important;
        display: flex !important;
        flex-direction: column !important;
        gap: 24px !important;
        font-family: var(--gh-font-b) !important;
        color: #1B1240 !important;
    }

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
        white-space: nowrap !important;
    }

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
    .gh-pay-kpi-num.is-amber { color: #FCD34D !important; }
    .gh-pay-kpi-num.is-emerald { color: #34D399 !important; }
    .gh-pay-kpi-label {
        font-size: 12px !important;
        font-weight: 600 !important;
        color: #D8D2EE !important;
    }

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

    button.gh-pay-btn-now,
    a.gh-pay-btn-now {
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        gap: 6px !important;
        background: #632FD1 !important;
        color: #FFFFFF !important;
        border: none !important;
        border-radius: 10px !important;
        padding: 10px 18px !important;
        margin: 0 !important;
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
    }

    .gh-pay-card {
        background: #FFFFFF !important;
        border: 1px solid #EBE7F7 !important;
        border-radius: 16px !important;
        padding: 24px !important;
        box-shadow: 0 4px 18px rgba(27, 18, 64, 0.03) !important;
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
    }
    .gh-pay-card-sub {
        font-size: 12.5px !important;
        color: #6B7280 !important;
    }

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
    .gh-pay-plan-info { min-width: 0 !important; flex: 1 1 auto !important; }
    .gh-pay-plan-cohort {
        display: inline-block !important;
        font-size: 10.5px !important;
        font-weight: 700 !important;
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
    }
    .gh-pay-plan-meta { font-size: 12px !important; color: #6B7280 !important; }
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
    .gh-pay-search-box {
        display: flex !important;
        align-items: center !important;
        gap: 10px !important;
        background: #FFFFFF !important;
        border: 1.5px solid #D8D2EE !important;
        border-radius: 12px !important;
        padding: 0 14px !important;
        height: 44px !important;
        min-width: 240px !important;
        flex: 0 1 320px !important;
        box-sizing: border-box !important;
        transition: border-color 0.2s ease, box-shadow 0.2s ease !important;
    }
    .gh-pay-search-box svg { flex-shrink: 0 !important; }
    .gh-pay-search-box:focus-within { border-color: #632FD1 !important; background: #FFFFFF !important; box-shadow: 0 0 0 3px rgba(99, 47, 209, 0.12) !important; }
    .gh-portal-wrapper .gh-pay-search-box input,
    .gh-portal-wrapper .gh-pay-search-box input[type="text"],
    .gh-pay-search-box input,
    .gh-pay-search-box input[type="text"],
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
        line-height: 42px !important;
        font-family: var(--gh-font-b) !important;
        font-size: 13.5px !important;
        color: #1B1240 !important;
        -webkit-appearance: none !important;
    }
    .gh-portal-wrapper .gh-pay-search-box input:focus,
    .gh-pay-search-box input:focus,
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
        font-size: 13px !important;
        color: #1B1240 !important;
    }

    .gh-table-wrap { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; }
    .gh-table { width: 100%; border-collapse: collapse; text-align: left; font-size: 13.5px; min-width: 760px; }
    .gh-table th {
        font-family: var(--gh-font-h);
        font-size: 11px;
        font-weight: 700;
        letter-spacing: 0.05em;
        color: #6B7280;
        text-transform: uppercase;
        padding: 12px 14px;
        border-bottom: 1.5px solid #EBE7F7;
        white-space: nowrap;
    }
    .gh-table td {
        padding: 14px;
        border-bottom: 1px solid #EBE7F7;
        color: #1B1240;
        vertical-align: middle;
        white-space: nowrap;
    }
    .gh-table tr:last-child td { border-bottom: none; }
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
    .gh-pay-badge-paid { background: #E8F8F0 !important; color: #047857 !important; }
    .gh-pay-badge-pending { background: #FEF3C7 !important; color: #B45309 !important; }
    .gh-pay-badge-failed { background: #FEE2E2 !important; color: #B91C1C !important; }
    .gh-pay-badge-neutral { background: #F3F4F6 !important; color: #374151 !important; }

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

    .gh-pay-mobile-list { display: none !important; flex-direction: column !important; gap: 12px !important; }
    .gh-pay-mobile-card {
        background: #FAF9FE !important;
        border: 1px solid #EBE7F7 !important;
        border-radius: 14px !important;
        padding: 15px !important;
        display: flex !important;
        flex-direction: column !important;
        gap: 10px !important;
    }
    .gh-pay-mob-top { display: flex !important; justify-content: space-between !important; align-items: center !important; gap: 8px !important; }
    .gh-pay-mob-order { font-family: var(--gh-font-h) !important; font-size: 13px !important; font-weight: 700 !important; color: #632FD1 !important; }
    .gh-pay-mob-title { font-family: var(--gh-font-h) !important; font-size: 14.5px !important; font-weight: 700 !important; color: #1B1240 !important; line-height: 1.35 !important; }
    .gh-pay-mob-meta {
        display: grid !important;
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        gap: 8px 12px !important;
        padding: 10px 0 !important;
        border-top: 1px dashed #DFD9F2 !important;
        border-bottom: 1px dashed #DFD9F2 !important;
        font-size: 12px !important;
    }
    .gh-pay-mob-label { display: block !important; font-size: 10.5px !important; font-weight: 700 !important; text-transform: uppercase !important; color: #6B7280 !important; margin-bottom: 2px !important; }
    .gh-pay-mob-val { color: #1B1240 !important; font-weight: 600 !important; overflow-wrap: break-word !important; }
    .gh-pay-mob-actions { display: flex !important; gap: 8px !important; flex-wrap: wrap !important; }
    .gh-pay-mob-actions button.gh-pay-receipt-btn,
    .gh-pay-mob-actions button.gh-pay-btn-now,
    .gh-pay-mob-actions a.gh-pay-btn-now {
        flex: 1 1 120px !important;
        padding: 9px 12px !important;
        justify-content: center !important;
    }

    .gh-pay-notice {
        background: #F4F1FB !important;
        border: 1px solid #ECE8F7 !important;
        border-radius: 12px !important;
        padding: 14px 18px !important;
        font-size: 12.5px !important;
        color: #4B5563 !important;
        line-height: 1.45 !important;
    }

    /* Receipt Modal */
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
    #gh-receipt-modal.gh-modal-overlay.active { display: flex !important; }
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
    #gh-receipt-modal .gh-receipt-brand { font-family: var(--gh-font-h) !important; font-size: 12px !important; font-weight: 800 !important; letter-spacing: 0.08em !important; color: #D8D2EE !important; }
    #gh-receipt-modal .gh-receipt-head-title { font-family: var(--gh-font-h) !important; font-size: 18px !important; font-weight: 700 !important; color: #FFFFFF !important; margin: 2px 0 0 0 !important; }
    #gh-receipt-modal button.gh-receipt-close {
        width: 34px !important; height: 34px !important; min-width: 34px !important; min-height: 34px !important;
        padding: 0 !important; margin: 0 !important; background: rgba(255, 255, 255, 0.12) !important; color: #FFFFFF !important;
        border: none !important; border-radius: 8px !important; font-size: 22px !important; line-height: 1 !important;
        cursor: pointer !important; box-shadow: none !important; display: inline-flex !important; align-items: center !important; justify-content: center !important;
    }
    #gh-receipt-modal .gh-receipt-body { padding: 20px 22px !important; overflow-y: auto !important; flex: 1 1 auto !important; }
    #gh-receipt-modal .gh-receipt-grid {
        display: grid !important; grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        gap: 12px !important; margin-bottom: 18px !important; padding-bottom: 16px !important; border-bottom: 1px dashed #D8D2EE !important;
    }
    #gh-receipt-modal .gh-rc-label { font-size: 10.5px !important; font-weight: 700 !important; text-transform: uppercase !important; color: #6B7280 !important; margin-bottom: 3px !important; }
    #gh-receipt-modal .gh-rc-val { font-size: 13px !important; font-weight: 600 !important; color: #1B1240 !important; overflow-wrap: break-word !important; }
    #gh-receipt-modal .gh-rc-items { background: #FAF9FE !important; border: 1px solid #EBE7F7 !important; border-radius: 12px !important; padding: 12px 14px !important; }
    #gh-receipt-modal .gh-rc-item-row { display: flex !important; justify-content: space-between !important; align-items: flex-start !important; gap: 12px !important; padding: 6px 0 !important; font-size: 13px !important; color: #1B1240 !important; }
    #gh-receipt-modal .gh-rc-total-row { display: flex !important; justify-content: space-between !important; align-items: center !important; padding-top: 12px !important; border-top: 1px solid #EBE7F7 !important; font-family: var(--gh-font-h) !important; font-size: 16px !important; font-weight: 700 !important; }
    #gh-receipt-modal .gh-receipt-footer {
        padding: 14px 22px !important; background: #FAF9FE !important; border-top: 1px solid #EBE7F7 !important;
        display: flex !important; justify-content: flex-end !important; gap: 10px !important; flex-wrap: wrap !important; flex-shrink: 0 !important;
    }
    #gh-receipt-modal button.gh-rc-btn-secondary {
        background: #FFFFFF !important; color: #1B1240 !important; border: 1px solid #D8D2EE !important; border-radius: 10px !important;
        padding: 9px 14px !important; min-height: 0 !important; height: auto !important; line-height: 1.25 !important;
        font-family: var(--gh-font-h) !important; font-size: 12.5px !important; font-weight: 600 !important; cursor: pointer !important; box-shadow: none !important;
    }
    #gh-receipt-modal button.gh-rc-btn-primary {
        background: #632FD1 !important; color: #FFFFFF !important; border: none !important; border-radius: 10px !important;
        padding: 9px 16px !important; min-height: 0 !important; height: auto !important; line-height: 1.25 !important;
        font-family: var(--gh-font-h) !important; font-size: 12.5px !important; font-weight: 600 !important; cursor: pointer !important;
        box-shadow: 0 4px 12px rgba(99, 47, 209, 0.25) !important;
    }

    .gh-toast-notice {
        position: fixed !important; bottom: 24px !important; right: 24px !important;
        background: #1B1240 !important; color: #FFFFFF !important; padding: 12px 20px !important;
        border-radius: 12px !important; font-family: var(--gh-font-h) !important; font-size: 13px !important;
        font-weight: 600 !important; box-shadow: 0 8px 24px rgba(0, 0, 0, 0.2) !important;
        z-index: 9999999 !important; display: none; align-items: center !important; gap: 8px !important;
    }

    @media (max-width: 1024px) {
        .gh-portal-wrapper { width: 100% !important; max-width: 100% !important; left: 0 !important; right: 0 !important; margin-left: 0 !important; margin-right: 0 !important; height: auto !important; }
        .gh-dash-grid { grid-template-columns: minmax(0, 1fr) !important; min-height: 0 !important; height: auto !important; }
        .gh-mobile-bar { display: flex !important; }
        .gh-sidebar { display: none; position: fixed !important; left: -320px !important; top: 0 !important; bottom: 0 !important; width: 280px !important; z-index: 99999 !important; box-shadow: 4px 0 24px rgba(0, 0, 0, 0.3) !important; }
        .gh-sidebar.gh-sidebar-open { display: flex !important; left: 0 !important; }
        .gh-sidebar-close { display: block !important; position: absolute !important; top: 16px !important; right: 18px !important; font-size: 26px !important; border: none !important; background: transparent !important; cursor: pointer !important; color: #6B7280 !important; padding: 0 !important; min-height: 0 !important; }
        .gh-main-area { padding: 20px 16px 32px !important; min-height: 0 !important; }
        .gh-pay-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)) !important; }
        .gh-pay-plans-grid { grid-template-columns: minmax(0, 1fr) !important; }
    }

    @media (max-width: 768px) {
        .gh-pay-desktop-table-wrap { display: none !important; }
        .gh-pay-mobile-list { display: flex !important; }
        .gh-pay-toolbar { flex-direction: column !important; align-items: stretch !important; gap: 12px !important; width: 100% !important; }
        .gh-pay-pills { width: 100% !important; }
        .gh-pay-search-box { width: 100% !important; flex: 1 1 100% !important; min-width: 0 !important; }
    }

    @media (max-width: 640px) {
        .gh-pay-title { font-size: 22px !important; }
        .gh-pay-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)) !important; gap: 10px !important; }
        .gh-pay-kpi-card { padding: 14px 12px !important; min-height: 92px !important; }
        .gh-pay-kpi-num { font-size: 18px !important; margin-bottom: 6px !important; }
        .gh-pay-kpi-label { font-size: 11px !important; }
        .gh-pay-card { padding: 18px 16px !important; }
        .gh-pay-plan-item { flex-direction: column !important; align-items: stretch !important; max-width: 100% !important; }
        .gh-pay-plan-right { flex-direction: row !important; flex-wrap: wrap !important; justify-content: space-between !important; align-items: center !important; gap: 8px 10px !important; width: 100% !important; max-width: 100% !important; min-width: 0 !important; padding-top: 10px !important; border-top: 1px dashed #DFD9F2 !important; }
        .gh-pay-plan-right a.gh-pay-btn-now,
        .gh-pay-plan-right button.gh-pay-btn-now { flex: 1 1 100% !important; width: 100% !important; max-width: 100% !important; justify-content: center !important; text-align: center !important; white-space: normal !important; }
        #gh-receipt-modal.gh-modal-overlay { padding: 16px 12px calc(84px + env(safe-area-inset-bottom, 0px)) 12px !important; }
        #gh-receipt-modal .gh-receipt-box { max-height: 100% !important; max-height: calc(100vh - 104px) !important; max-height: calc(100dvh - 104px) !important; }
        #gh-receipt-modal .gh-receipt-grid { grid-template-columns: minmax(0, 1fr) !important; gap: 10px !important; }
        #gh-receipt-modal .gh-receipt-footer { justify-content: stretch !important; }
        #gh-receipt-modal .gh-receipt-footer > * { flex: 1 1 120px !important; }
    }
    </style>

    <div class="gh-portal-wrapper">
        <div class="gh-mobile-bar">
            <a href="?tab=purchase_history" class="gh-mobile-bar-brand">THE GROWTH HUB</a>
            <button class="gh-hamburger" type="button" onclick="ghToggleMobileMenu()">&#9776;</button>
        </div>

        <div class="gh-dash-grid">
            <aside class="gh-sidebar" id="gh-sidebar">
                <button type="button" class="gh-sidebar-close" onclick="ghToggleMobileMenu()">&times;</button>
                <a href="?tab=purchase_history" class="gh-brand">THE GROWTH HUB</a>

                <div class="gh-user-badge">
                    <div class="gh-user-name"><?php echo esc_html( strtoupper( $display_name ) ); ?></div>
                    <div class="gh-user-role"><?php echo esc_html( $role_label ); ?></div>
                </div>

                <ul class="gh-nav-list">
                    <li class="gh-nav-item"><a href="?tab=dashboard">Dashboard</a></li>
                    <li class="gh-nav-item"><a href="?tab=my-courses">My Courses</a></li>
                    <li class="gh-nav-item"><a href="?tab=weekly-check-in">Weekly Check-in</a></li>
                    <li class="gh-nav-item"><a href="?tab=assignments">Assignments</a></li>
                    <li class="gh-nav-item"><a href="?tab=my-certificates">Certificates</a></li>
                    <li class="gh-nav-item"><a href="?tab=talent-profile">Talent Profile</a></li>
                    <li class="gh-nav-item active"><a href="?tab=purchase_history">Payments</a></li>
                </ul>
            </aside>

            <main class="gh-main-area">
                <div class="gh-student-payments-canvas">
                    <div class="gh-pay-header">
                        <div>
                            <span class="gh-pay-eyebrow">Billing &amp; Tuition</span>
                            <h1 class="gh-pay-title">Payments &amp; Receipts</h1>
                            <p class="gh-pay-subtitle">
                                Review completed tuition payments, pending invoices, enrolled program status, and downloadable payment receipts.
                            </p>
                        </div>
                        <div class="gh-pay-header-meta">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#632FD1" stroke-width="2.2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                            <span><?php echo esc_html( $display_name ); ?></span>
                        </div>
                    </div>

                    <!-- 4 Dark KPI Cards (#1B1240) -->
                    <div class="gh-pay-kpi-grid">
                        <div class="gh-pay-kpi-card">
                            <div class="gh-pay-kpi-num is-emerald" id="ghTestTotalPaid"><?php echo esc_html( $currency . number_format( $total_paid, 2 ) ); ?></div>
                            <div class="gh-pay-kpi-label">Total Paid</div>
                        </div>
                        <div class="gh-pay-kpi-card">
                            <div class="gh-pay-kpi-num is-amber" id="ghTestPendingDue"><?php echo esc_html( $currency . number_format( $pending_due, 2 ) ); ?></div>
                            <div class="gh-pay-kpi-label">Pending Balance</div>
                        </div>
                        <div class="gh-pay-kpi-card">
                            <div class="gh-pay-kpi-num" id="ghTestPaidCount"><?php echo esc_html( $paid_count ); ?></div>
                            <div class="gh-pay-kpi-label">Completed Payments</div>
                        </div>
                        <div class="gh-pay-kpi-card">
                            <div class="gh-pay-kpi-num"><?php echo esc_html( count( $course_plans ) ); ?></div>
                            <div class="gh-pay-kpi-label">Active Programs</div>
                        </div>
                    </div>

                    <!-- Action Required Banner -->
                    <div class="gh-pay-alert-banner" id="ghTestAlertBanner">
                        <div class="gh-pay-alert-left">
                            <div class="gh-pay-alert-icon">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
                            </div>
                            <div>
                                <h3 class="gh-pay-alert-title">Action Required: #GH-2049 (₦45,000.00)</h3>
                                <p class="gh-pay-alert-desc">
                                    WordPress from zero to hero (Installment 2) &mdash; Complete checkout to keep your cohort access active.
                                </p>
                            </div>
                        </div>
                        <a href="<?php echo esc_url( home_url( '/courses/wordpress-from-zero-to-hero/' ) ); ?>" class="gh-pay-btn-now">
                            Complete Payment &rarr;
                        </a>
                    </div>

                    <!-- Enrolled Programs & Tuition Status -->
                    <div class="gh-pay-card">
                        <div class="gh-pay-card-head">
                            <h2>Enrolled Programs &amp; Tuition Status</h2>
                            <span class="gh-pay-card-sub"><?php echo esc_html( count( $course_plans ) ); ?> active tracks</span>
                        </div>
                        <div class="gh-pay-plans-grid">
                            <?php foreach ( $course_plans as $idx => $plan ) : ?>
                                <div class="gh-pay-plan-item">
                                    <div class="gh-pay-plan-info">
                                        <span class="gh-pay-plan-cohort"><?php echo esc_html( $plan['cohort'] ); ?></span>
                                        <h3 class="gh-pay-plan-title"><?php echo esc_html( $plan['title'] ); ?></h3>
                                        <div class="gh-pay-plan-meta" id="ghTestPlanMeta<?php echo (int) $idx; ?>"><?php echo esc_html( $plan['meta_text'] ); ?></div>
                                    </div>
                                    <div class="gh-pay-plan-right">
                                        <div class="gh-pay-plan-amount" id="ghTestPlanFee<?php echo (int) $idx; ?>"><?php echo esc_html( $plan['fee_display'] ); ?></div>
                                        <span class="gh-pay-badge <?php echo esc_attr( $plan['status_class'] ); ?>" id="ghTestPlanBadge<?php echo (int) $idx; ?>">
                                            <?php echo esc_html( $plan['status_label'] ); ?>
                                        </span>
                                        <?php if ( 'gh-pay-badge-pending' === $plan['status_class'] ) : ?>
                                            <a href="<?php echo esc_url( home_url( '/courses/' . sanitize_title( $plan['title'] ) . '/' ) ); ?>" class="gh-pay-btn-now" style="padding: 6px 12px !important; font-size: 11.5px !important;">
                                                Pay Balance
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Payment History & Receipts -->
                    <div class="gh-pay-card">
                        <div class="gh-pay-card-head">
                            <h2>Payment History &amp; Receipts</h2>
                            <span class="gh-pay-card-sub"><?php echo esc_html( count( $payments ) ); ?> total records</span>
                        </div>

                        <div class="gh-pay-toolbar">
                            <div class="gh-pay-pills">
                                <button type="button" class="gh-pay-filter-btn active" data-filter="all" onclick="ghFilterPayments('all', this)">All (4)</button>
                                <button type="button" class="gh-pay-filter-btn" data-filter="paid" onclick="ghFilterPayments('paid', this)">Paid</button>
                                <button type="button" class="gh-pay-filter-btn" data-filter="pending" onclick="ghFilterPayments('pending', this)">Pending</button>
                                <button type="button" class="gh-pay-filter-btn" data-filter="other" onclick="ghFilterPayments('other', this)">Failed / Cancelled</button>
                            </div>

                            <div class="gh-courses-search-wrap gh-pay-search-box">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#8C82B5" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                                <input type="text" class="gh-course-search-input" id="ghPaySearchInput" placeholder="Search order #, course or ref..." onkeyup="ghApplyPaymentsFilter()" />
                            </div>
                        </div>

                        <div class="gh-table-wrap gh-pay-desktop-table-wrap">
                            <table class="gh-table">
                                <thead>
                                    <tr>
                                        <th>ORDER #</th>
                                        <th>COURSE / PROGRAM</th>
                                        <th>DATE</th>
                                        <th>METHOD &amp; REF</th>
                                        <th>AMOUNT</th>
                                        <th>STATUS</th>
                                        <th style="text-align: right;">ACTION</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ( $payments as $tx ) :
                                        $search_blob = strtolower( $tx['order_number'] . ' ' . $tx['title'] . ' ' . $tx['method'] . ' ' . $tx['reference'] );
                                        ?>
                                        <tr class="gh-pay-filter-item"
                                            id="ghDeskRow_<?php echo esc_attr( $tx['id'] ); ?>"
                                            data-status="<?php echo esc_attr( $tx['status_key'] ); ?>"
                                            data-search="<?php echo esc_attr( $search_blob ); ?>">
                                            <td><strong style="color: #632FD1; font-family: 'Poppins', sans-serif;"><?php echo esc_html( $tx['order_number'] ); ?></strong></td>
                                            <td><span class="gh-pay-table-course"><?php echo esc_html( $tx['title'] ); ?></span></td>
                                            <td><?php echo esc_html( $tx['date_display'] ); ?></td>
                                            <td>
                                                <strong><?php echo esc_html( $tx['method'] ); ?></strong>
                                                <span class="gh-pay-method-sub"><?php echo esc_html( $tx['reference'] ); ?></span>
                                            </td>
                                            <td><strong style="color: #1B1240; font-family: 'Poppins', sans-serif;"><?php echo esc_html( $tx['amount_display'] ); ?></strong></td>
                                            <td><span class="gh-pay-badge <?php echo esc_attr( $tx['status_class'] ); ?>" id="ghDeskBadge_<?php echo esc_attr( $tx['id'] ); ?>"><?php echo esc_html( $tx['status_label'] ); ?></span></td>
                                            <td style="text-align: right;">
                                                <div style="display: inline-flex; align-items: center; gap: 8px; justify-content: flex-end;">
                                                    <?php if ( $tx['is_pending'] ) : ?>
                                                        <a href="<?php echo esc_url( home_url( '/courses/wordpress-from-zero-to-hero/' ) ); ?>" class="gh-pay-btn-now" id="ghDeskPayBtn_<?php echo esc_attr( $tx['id'] ); ?>" style="padding: 6px 11px !important; font-size: 11.5px !important;">Pay Now</a>
                                                    <?php endif; ?>
                                                    <button type="button" class="gh-pay-receipt-btn" onclick="ghOpenReceiptModal('<?php echo esc_js( $tx['id'] ); ?>')">Receipt</button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="gh-pay-mobile-list">
                            <?php foreach ( $payments as $tx ) :
                                $search_blob = strtolower( $tx['order_number'] . ' ' . $tx['title'] . ' ' . $tx['method'] . ' ' . $tx['reference'] );
                                ?>
                                <div class="gh-pay-mobile-card gh-pay-filter-item"
                                     id="ghMobCard_<?php echo esc_attr( $tx['id'] ); ?>"
                                     data-status="<?php echo esc_attr( $tx['status_key'] ); ?>"
                                     data-search="<?php echo esc_attr( $search_blob ); ?>">
                                    <div class="gh-pay-mob-top">
                                        <span class="gh-pay-mob-order"><?php echo esc_html( $tx['order_number'] ); ?></span>
                                        <span class="gh-pay-badge <?php echo esc_attr( $tx['status_class'] ); ?>" id="ghMobBadge_<?php echo esc_attr( $tx['id'] ); ?>"><?php echo esc_html( $tx['status_label'] ); ?></span>
                                    </div>
                                    <div class="gh-pay-mob-title"><?php echo esc_html( $tx['title'] ); ?></div>
                                    <div class="gh-pay-mob-meta">
                                        <div><span class="gh-pay-mob-label">Amount</span><span class="gh-pay-mob-val"><?php echo esc_html( $tx['amount_display'] ); ?></span></div>
                                        <div><span class="gh-pay-mob-label">Date</span><span class="gh-pay-mob-val"><?php echo esc_html( $tx['date_display'] ); ?></span></div>
                                        <div><span class="gh-pay-mob-label">Method</span><span class="gh-pay-mob-val"><?php echo esc_html( $tx['method'] ); ?></span></div>
                                        <div><span class="gh-pay-mob-label">Reference</span><span class="gh-pay-mob-val"><?php echo esc_html( $tx['reference'] ); ?></span></div>
                                    </div>
                                    <div class="gh-pay-mob-actions">
                                        <?php if ( $tx['is_pending'] ) : ?>
                                            <a href="<?php echo esc_url( home_url( '/courses/wordpress-from-zero-to-hero/' ) ); ?>" class="gh-pay-btn-now" id="ghMobPayBtn_<?php echo esc_attr( $tx['id'] ); ?>">Pay Now</a>
                                        <?php endif; ?>
                                        <button type="button" class="gh-pay-receipt-btn" onclick="ghOpenReceiptModal('<?php echo esc_js( $tx['id'] ); ?>')">View Receipt</button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div id="ghPayNoMatch" style="display: none; text-align: center; padding: 34px 16px; color: #6B7280; font-size: 13.5px;">
                            No payment records match your search or selected filter.
                        </div>
                    </div>

                    <div class="gh-pay-notice">
                        All receipts reflect verified checkout records on The Growth Hub. Contact the Ops &amp; Billing support team if you paid via direct bank transfer awaiting confirmation.
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- Receipt Details Modal -->
    <div class="gh-modal-overlay" id="gh-receipt-modal" onclick="if(event.target===this) ghCloseReceiptModal();">
        <div class="gh-receipt-box">
            <div class="gh-receipt-top">
                <div>
                    <div class="gh-receipt-brand">THE GROWTH HUB</div>
                    <h2 class="gh-receipt-head-title">Official Payment Receipt</h2>
                </div>
                <button type="button" class="gh-receipt-close" onclick="ghCloseReceiptModal()" aria-label="Close modal">&times;</button>
            </div>
            <div class="gh-receipt-body">
                <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; margin-bottom: 16px;">
                    <span id="ghRcOrderNum" style="font-family:'Poppins',sans-serif; font-size:15px; font-weight:700; color:#632FD1;"></span>
                    <span id="ghRcStatusBadge" class="gh-pay-badge"></span>
                </div>
                <div class="gh-receipt-grid">
                    <div><div class="gh-rc-label">Student</div><div class="gh-rc-val" id="ghRcStudent"></div></div>
                    <div><div class="gh-rc-label">Date</div><div class="gh-rc-val" id="ghRcDate"></div></div>
                    <div><div class="gh-rc-label">Payment Method</div><div class="gh-rc-val" id="ghRcMethod"></div></div>
                    <div><div class="gh-rc-label">Reference</div><div class="gh-rc-val" id="ghRcRef"></div></div>
                </div>
                <div class="gh-rc-items">
                    <div class="gh-rc-label" style="margin-bottom: 6px;">Itemized Program Charges</div>
                    <div id="ghRcItemsList"></div>
                    <div class="gh-rc-total-row">
                        <span>Total</span>
                        <span id="ghRcTotal" style="color: #632FD1;"></span>
                    </div>
                </div>
            </div>
            <div class="gh-receipt-footer">
                <button type="button" class="gh-rc-btn-secondary" onclick="ghCloseReceiptModal()">Close</button>
                <button type="button" class="gh-rc-btn-primary" onclick="ghPrintReceiptModal()">Print / Save PDF</button>
            </div>
        </div>
    </div>

    <div class="gh-toast-notice" id="gh-payments-toast">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#04D361" stroke-width="2.5"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
        <span id="gh-payments-toast-msg"></span>
    </div>

    <script>
    var ghPaymentsReceipts = <?php echo wp_json_encode( $receipts_lookup ); ?>;
    var ghPayCurrentFilter = 'all';
    var ghActiveReceiptId  = '';

    function ghToggleMobileMenu() {
        var sidebar = document.getElementById('gh-sidebar');
        if (sidebar) sidebar.classList.toggle('gh-sidebar-open');
    }

    function ghShowPaymentsToast(msg) {
        var t = document.getElementById('gh-payments-toast');
        var m = document.getElementById('gh-payments-toast-msg');
        if (t && m) {
            m.textContent = msg;
            t.style.display = 'flex';
            setTimeout(function() { t.style.display = 'none'; }, 3600);
        }
    }

    function ghFilterPayments(statusKey, btn) {
        ghPayCurrentFilter = statusKey;
        document.querySelectorAll('.gh-pay-filter-btn').forEach(function(b) {
            b.classList.remove('active');
        });
        if (btn) btn.classList.add('active');
        ghApplyPaymentsFilter();
    }

    function ghApplyPaymentsFilter() {
        var searchEl = document.getElementById('ghPaySearchInput');
        var query    = searchEl ? searchEl.value.toLowerCase().trim() : '';
        var items    = document.querySelectorAll('.gh-pay-filter-item');
        var anyVisible = false;

        items.forEach(function(el) {
            var st   = el.getAttribute('data-status') || '';
            var text = el.getAttribute('data-search') || '';
            var matches = (ghPayCurrentFilter === 'all' || st === ghPayCurrentFilter) && (query === '' || text.indexOf(query) !== -1);
            if (matches) {
                el.style.removeProperty('display');
                anyVisible = true;
            } else {
                el.style.setProperty('display', 'none', 'important');
            }
        });

        var noMatch = document.getElementById('ghPayNoMatch');
        if (noMatch) noMatch.style.display = anyVisible ? 'none' : 'block';
    }

    function ghSimulatePayInvoice(id) {
        var rec = ghPaymentsReceipts[id];
        if (!rec) return;
        rec.status_key = 'paid';
        rec.status_label = 'Paid';
        rec.status_class = 'gh-pay-badge-paid';

        ['ghDeskRow_' + id, 'ghMobCard_' + id].forEach(function(rowId) {
            var el = document.getElementById(rowId);
            if (el) el.setAttribute('data-status', 'paid');
        });
        ['ghDeskBadge_' + id, 'ghMobBadge_' + id].forEach(function(bId) {
            var b = document.getElementById(bId);
            if (b) { b.className = 'gh-pay-badge gh-pay-badge-paid'; b.textContent = 'Paid'; }
        });
        ['ghDeskPayBtn_' + id, 'ghMobPayBtn_' + id].forEach(function(btnId) {
            var btn = document.getElementById(btnId);
            if (btn) btn.style.display = 'none';
        });

        var banner = document.getElementById('ghTestAlertBanner');
        if (banner) banner.style.display = 'none';
        document.getElementById('ghTestTotalPaid').textContent = '₦280,000.00';
        var dueEl = document.getElementById('ghTestPendingDue');
        dueEl.textContent = '₦0.00';
        dueEl.classList.remove('is-amber');
        document.getElementById('ghTestPaidCount').textContent = '3';
        document.getElementById('ghTestPlanFee1').textContent = '₦130,000.00';
        document.getElementById('ghTestPlanMeta1').textContent = 'Verified via Paystack preview';
        var pBadge = document.getElementById('ghTestPlanBadge1');
        pBadge.className = 'gh-pay-badge gh-pay-badge-paid';
        pBadge.textContent = 'Paid in Full';

        ghApplyPaymentsFilter();
        ghShowPaymentsToast('Preview payment #GH-2049 marked as Paid!');
    }

    function ghOpenReceiptModal(id) {
        var rec = ghPaymentsReceipts ? ghPaymentsReceipts[id] : null;
        if (!rec) return;
        ghActiveReceiptId = id;

        document.getElementById('ghRcOrderNum').textContent = rec.order_number;
        document.getElementById('ghRcStudent').textContent  = rec.student_name + ' (' + rec.student_email + ')';
        document.getElementById('ghRcDate').textContent     = rec.date_full;
        document.getElementById('ghRcMethod').textContent   = rec.method;
        document.getElementById('ghRcRef').textContent      = rec.reference;
        document.getElementById('ghRcTotal').textContent    = rec.amount_display;

        var badge = document.getElementById('ghRcStatusBadge');
        badge.className = 'gh-pay-badge ' + rec.status_class;
        badge.textContent = rec.status_label;

        var listEl = document.getElementById('ghRcItemsList');
        listEl.innerHTML = '';
        rec.items.forEach(function(it) {
            var row = document.createElement('div');
            row.className = 'gh-rc-item-row';
            var left = document.createElement('span');
            left.textContent = it.name;
            var right = document.createElement('strong');
            right.textContent = it.formatted;
            row.appendChild(left);
            row.appendChild(right);
            listEl.appendChild(row);
        });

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
        rec.items.forEach(function(it) {
            itemsHtml += '<tr><td style="padding:10px 0;border-bottom:1px solid #EBE7F7;">' + ghEscapeReceiptHtml(it.name) + '</td><td style="padding:10px 0;border-bottom:1px solid #EBE7F7;text-align:right;font-weight:700;">' + ghEscapeReceiptHtml(it.formatted) + '</td></tr>';
        });
        var win = window.open('', '_blank', 'width=720,height=820');
        if (!win) { window.print(); return; }
        win.document.write(
            '<!doctype html><html><head><title>Receipt ' + ghEscapeReceiptHtml(rec.order_number) + '</title>' +
            '<style>body{font-family:Arial,sans-serif;color:#1B1240;margin:40px;}.box{max-width:600px;margin:0 auto;border:1px solid #EBE7F7;border-radius:14px;overflow:hidden;}' +
            '.top{background:#1B1240;color:#fff;padding:24px 28px;display:flex;justify-content:space-between;align-items:center;}.body{padding:28px;}' +
            '.grid{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:22px;}.lbl{font-size:11px;color:#6B7280;text-transform:uppercase;font-weight:700;}' +
            '.val{font-size:14px;font-weight:600;}table{width:100%;border-collapse:collapse;}</style></head><body><div class="box">' +
            '<div class="top"><div><div style="font-size:11px;letter-spacing:1.5px;color:#D8D2EE;">THE GROWTH HUB</div>' +
            '<h2 style="margin:4px 0 0;font-size:20px;">Payment Receipt ' + ghEscapeReceiptHtml(rec.order_number) + '</h2></div>' +
            '<span>' + ghEscapeReceiptHtml(rec.status_label) + '</span></div><div class="body"><div class="grid">' +
            '<div><div class="lbl">Student</div><div class="val">' + ghEscapeReceiptHtml(rec.student_name) + '</div></div>' +
            '<div><div class="lbl">Date</div><div class="val">' + ghEscapeReceiptHtml(rec.date_full) + '</div></div>' +
            '<div><div class="lbl">Method</div><div class="val">' + ghEscapeReceiptHtml(rec.method) + '</div></div>' +
            '<div><div class="lbl">Reference</div><div class="val">' + ghEscapeReceiptHtml(rec.reference) + '</div></div></div>' +
            '<table>' + itemsHtml + '<tr><td style="padding:14px 0 0;font-weight:700;">Total</td><td style="padding:14px 0 0;text-align:right;font-weight:700;color:#632FD1;">' + ghEscapeReceiptHtml(rec.amount_display) + '</td></tr></table>' +
            '</div></div><script>window.onload=function(){window.print();};<\/script></body></html>'
        );
        win.document.close();
    }

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            var modal = document.getElementById('gh-receipt-modal');
            if (modal && modal.classList.contains('active')) ghCloseReceiptModal();
        }
    });
    </script>
    <?php
    return ob_get_clean();
}
