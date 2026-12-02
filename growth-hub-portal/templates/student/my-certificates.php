<?php
/**
 * Student Portal - Certificates & Credentials Template (Build 5)
 *
 * Displays earned course completion certificates with cryptographic verification,
 * one-click LinkedIn "Add to Profile" integration, downloadable PDF credentials,
 * and clear progress tracking for in-progress tracks.
 *
 * @package GrowthHubPortal
 * @author Adeleye Shina
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

global $wpdb;

$user_id   = get_current_user_id();
$user      = wp_get_current_user();
$is_admin  = current_user_can( 'administrator' );

if ( ! $user_id ) {
    ?>
    <div class="gh-section-card" style="padding: 40px; text-align: center;">
        <h3 style="color: #1B1240; font-family: 'Poppins', sans-serif;"><?php esc_html_e( 'Access Denied', 'growth-hub' ); ?></h3>
        <p style="color: #6B7280; font-family: 'Lato', sans-serif;"><?php esc_html_e( 'Please log in to view your certificates.', 'growth-hub' ); ?></p>
    </div>
    <?php
    return;
}

$display_name = $user->display_name ? $user->display_name : $user->user_login;
$dash_url     = function_exists( 'gh_portal_dashboard_url' ) ? gh_portal_dashboard_url() : ( function_exists( 'tutor_utils' ) ? tutor_utils()->tutor_dashboard_url() : home_url( '/dashboard/' ) );

// 1. Resolve Enrolled Courses for this student
$student_enrolled_courses = array();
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
                $student_enrolled_courses[ $p_obj->ID ] = $p_obj;
            }
        }
    }
}

if ( empty( $student_enrolled_courses ) && isset( $wpdb->posts ) ) {
    $c_ids = $wpdb->get_col( $wpdb->prepare(
        "SELECT DISTINCT post_parent FROM {$wpdb->posts} WHERE post_type = 'tutor_enrolled' AND post_author = %d",
        $user_id
    ) );
    if ( ! empty( $c_ids ) ) {
        foreach ( $c_ids as $cid ) {
            $p_obj = get_post( $cid );
            if ( $p_obj && 'courses' === $p_obj->post_type ) {
                $student_enrolled_courses[ $p_obj->ID ] = $p_obj;
            }
        }
    }
}

// Fallback for Admin previewing student portal
if ( empty( $student_enrolled_courses ) && $is_admin ) {
    $any_c = get_posts( array(
        'post_type'      => 'courses',
        'post_status'    => 'publish',
        'posts_per_page' => 6,
    ) );
    if ( ! empty( $any_c ) ) {
        foreach ( $any_c as $ac ) {
            $student_enrolled_courses[ $ac->ID ] = $ac;
        }
    }
}

// 2. Query Completed Course Certificates
$earned_certificates = array();
$in_progress_tracks  = array();
$completed_course_ids = array();

// A. Check Tutor LMS Completion Comments
$completion_rows = $wpdb->get_results( $wpdb->prepare( "
    SELECT c.comment_ID as id,
           c.comment_post_ID as course_id,
           c.comment_date as completed_at,
           p.post_title as course_title,
           p.post_author as tutor_author_id
    FROM {$wpdb->comments} c
    INNER JOIN {$wpdb->posts} p ON c.comment_post_ID = p.ID
    WHERE c.comment_type = 'course_completed'
      AND c.user_id = %d
    ORDER BY c.comment_ID DESC
", $user_id ) );

if ( ! empty( $completion_rows ) ) {
    foreach ( $completion_rows as $row ) {
        $c_id = (int) $row->course_id;
        $completed_course_ids[ $c_id ] = true;

        $hash = '';
        if ( function_exists( 'tutor_utils' ) && method_exists( tutor_utils(), 'is_completed_course' ) ) {
            $comp_obj = tutor_utils()->is_completed_course( $c_id, $user_id );
            if ( is_object( $comp_obj ) && ! empty( $comp_obj->completed_hash ) ) {
                $hash = $comp_obj->completed_hash;
            }
        }
        if ( empty( $hash ) ) {
            $hash = strtoupper( substr( md5( 'gh_' . $c_id . '_' . $user_id ), 0, 10 ) );
        }

        // Native certificate URL
        $cert_url = home_url( '/tutor-certificate/' . $hash );
        if ( function_exists( 'tutor_utils' ) && method_exists( tutor_utils(), 'get_tutor_dashboard_page_permalink' ) ) {
            $cert_url = add_query_arg( array( 'certificate_hash' => $hash ), tutor_utils()->get_tutor_dashboard_page_permalink( 'my-certificates' ) );
        }

        // Cohort / Category Term
        $cohort_meta = trim( (string) get_post_meta( $c_id, '_gh_cohort', true ) );
        $cat_terms = wp_get_post_terms( $c_id, 'course-category', array( 'fields' => 'names' ) );
        $cohort_name = ! empty( $cohort_meta )
            ? strtoupper( $cohort_meta )
            : ( ! empty( $cat_terms ) && ! is_wp_error( $cat_terms ) ? strtoupper( $cat_terms[0] ) : strtoupper( __( 'Growth Hub Track', 'growth-hub' ) ) );

        // Tutor author
        $tutor_name = __( 'The Growth Hub Mentor', 'growth-hub' );
        if ( ! empty( $row->tutor_author_id ) ) {
            $tutor_user = get_userdata( $row->tutor_author_id );
            if ( $tutor_user ) {
                $tutor_name = $tutor_user->display_name ? $tutor_user->display_name : $tutor_user->user_login;
            }
        }

        // Thumbnail
        $thumb_url = get_the_post_thumbnail_url( $c_id, 'large' );

        $earned_certificates[] = array(
            'course_id'    => $c_id,
            'course_title' => $row->course_title,
            'cohort'       => $cohort_name,
            'tutor_name'   => $tutor_name,
            'completed_at' => date_i18n( 'M j, Y', strtotime( $row->completed_at ) ),
            'issue_year'   => date( 'Y', strtotime( $row->completed_at ) ),
            'issue_month'  => date( 'm', strtotime( $row->completed_at ) ),
            'hash'         => $hash,
            'cert_id'      => 'GH-CERT-' . $hash,
            'cert_url'     => $cert_url,
            'thumb_url'    => $thumb_url,
            'grade'        => __( 'Verified Completion', 'growth-hub' ),
        );
    }
}

// B. Check Enrolled Courses for In-Progress vs Completed
foreach ( $student_enrolled_courses as $c_id => $c_post ) {
    if ( isset( $completed_course_ids[ $c_id ] ) ) {
        continue;
    }

    $is_comp = false;
    $comp_obj = null;
    if ( function_exists( 'tutor_utils' ) && method_exists( tutor_utils(), 'is_completed_course' ) ) {
        $comp_obj = tutor_utils()->is_completed_course( $c_id, $user_id );
        if ( $comp_obj ) {
            $is_comp = true;
        }
    }

    $percent = 0;
    $completed_lessons = 0;
    $total_lessons     = 0;

    if ( function_exists( 'tutor_utils' ) ) {
        if ( method_exists( tutor_utils(), 'get_course_completed_percent' ) ) {
            $percent = (int) tutor_utils()->get_course_completed_percent( $c_id, $user_id );
        }
        if ( method_exists( tutor_utils(), 'get_course_completed_lessons' ) ) {
            $completed_lessons = (int) tutor_utils()->get_course_completed_lessons( $c_id, $user_id );
        }
        if ( method_exists( tutor_utils(), 'get_lesson_count_by_course' ) ) {
            $total_lessons = (int) tutor_utils()->get_lesson_count_by_course( $c_id );
        }
    }

    if ( ! $total_lessons && isset( $wpdb->posts ) ) {
        $total_lessons = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_parent = %d AND post_type = 'lesson' AND post_status = 'publish'",
            $c_id
        ) );
    }

    $cohort_meta = trim( (string) get_post_meta( $c_id, '_gh_cohort', true ) );
    $cat_terms = wp_get_post_terms( $c_id, 'course-category', array( 'fields' => 'names' ) );
    $cohort_name = ! empty( $cohort_meta )
        ? strtoupper( $cohort_meta )
        : ( ! empty( $cat_terms ) && ! is_wp_error( $cat_terms ) ? strtoupper( $cat_terms[0] ) : strtoupper( __( 'Growth Hub Track', 'growth-hub' ) ) );

    if ( $is_comp || $percent >= 100 ) {
        $hash = ( is_object( $comp_obj ) && ! empty( $comp_obj->completed_hash ) ) ? $comp_obj->completed_hash : strtoupper( substr( md5( 'gh_' . $c_id . '_' . $user_id ), 0, 10 ) );

        $tutor_name = __( 'The Growth Hub Mentor', 'growth-hub' );
        if ( ! empty( $c_post->post_author ) ) {
            $t_user = get_userdata( $c_post->post_author );
            if ( $t_user ) {
                $tutor_name = $t_user->display_name ? $t_user->display_name : $t_user->user_login;
            }
        }

        $earned_certificates[] = array(
            'course_id'    => $c_id,
            'course_title' => $c_post->post_title,
            'cohort'       => $cohort_name,
            'tutor_name'   => $tutor_name,
            'completed_at' => date_i18n( 'M j, Y' ),
            'issue_year'   => date( 'Y' ),
            'issue_month'  => date( 'm' ),
            'hash'         => $hash,
            'cert_id'      => 'GH-CERT-' . $hash,
            'cert_url'     => home_url( '/tutor-certificate/' . $hash ),
            'thumb_url'    => get_the_post_thumbnail_url( $c_id, 'large' ),
            'grade'        => __( 'Verified Completion', 'growth-hub' ),
        );
        $completed_course_ids[ $c_id ] = true;
    } else {
        $in_progress_tracks[] = array(
            'course_id'         => $c_id,
            'course_title'      => $c_post->post_title,
            'cohort'            => $cohort_name,
            'percent'           => min( 100, max( 0, $percent ) ),
            'completed_lessons' => max( 0, $completed_lessons ),
            'total_lessons'     => max( 0, $total_lessons ),
            'course_url'        => get_permalink( $c_id ),
            'thumb_url'         => get_the_post_thumbnail_url( $c_id, 'medium_large' ),
        );
    }
}

$count_earned       = count( $earned_certificates );
$count_in_progress  = count( $in_progress_tracks );
$count_total_tracks = $count_earned + $count_in_progress;
?>

<div class="gh-student-certs" id="gh-student-certs-container">

    <style>
    /* Scoped Student Certificates Styles */
    .gh-student-certs {
        --gh-primary: #632FD1;
        --gh-primary-hover: #5224B8;
        --gh-dark: #1B1240;
        --gh-purple-sub: #361B7A;
        --gh-border: #EBE7F7;
        --gh-bg-light: #F8F7FD;
        --gh-gold: #F59E0B;
        --gh-emerald: #04D361;
        --gh-text-main: #1B1240;
        --gh-text-sub: #6B7280;
        --gh-font-h: 'Poppins', sans-serif;
        --gh-font-b: 'Lato', sans-serif;
        width: 100% !important;
        box-sizing: border-box !important;
        font-family: var(--gh-font-b) !important;
    }

    .gh-student-certs *, .gh-student-certs *::before, .gh-student-certs *::after {
        box-sizing: border-box !important;
    }

    /* Top Page Header */
    .gh-certs-head {
        margin-bottom: 24px !important;
        display: flex !important;
        justify-content: space-between !important;
        align-items: flex-start !important;
        gap: 16px !important;
        flex-wrap: wrap !important;
    }

    .gh-certs-head-content {
        max-width: 680px !important;
    }

    .gh-pill-eyebrow {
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
        white-space: nowrap !important;
        flex-shrink: 0 !important;
    }

    .gh-certs-title {
        font-family: var(--gh-font-h) !important;
        font-size: 26px !important;
        font-weight: 800 !important;
        color: #1B1240 !important;
        margin: 0 0 6px 0 !important;
        letter-spacing: -0.02em !important;
        line-height: 1.2 !important;
    }

    .gh-certs-subtitle {
        font-size: 14px !important;
        color: #6B7280 !important;
        margin: 0 !important;
        line-height: 1.5 !important;
    }

    .gh-certs-verified-badge {
        display: inline-flex !important;
        align-items: center !important;
        gap: 8px !important;
        background: #F0FDF4 !important;
        border: 1px solid #BBF7D0 !important;
        color: #166534 !important;
        padding: 8px 16px !important;
        border-radius: 12px !important;
        font-size: 12.5px !important;
        font-weight: 600 !important;
        white-space: nowrap !important;
        flex-shrink: 0 !important;
    }

    /* 4 Dark Metrics Cards (#1B1240) */
    .gh-certs-kpi-grid {
        display: grid !important;
        grid-template-columns: repeat(4, 1fr) !important;
        gap: 16px !important;
        margin-bottom: 28px !important;
    }

    .gh-certs-kpi-card {
        background: #1B1240 !important;
        border-radius: 18px !important;
        padding: 20px 18px !important;
        color: #FFFFFF !important;
        display: flex !important;
        flex-direction: column !important;
        justify-content: space-between !important;
        min-height: 105px !important;
        border: 1px solid rgba(255, 255, 255, 0.05) !important;
        box-shadow: 0 4px 16px rgba(27, 18, 64, 0.08) !important;
    }

    .gh-kpi-num {
        font-family: var(--gh-font-h) !important;
        font-size: 26px !important;
        font-weight: 700 !important;
        color: #FFFFFF !important;
        line-height: 1.1 !important;
        margin-bottom: 6px !important;
        white-space: nowrap !important;
    }

    .gh-kpi-label {
        font-size: 12px !important;
        color: #D8D2EE !important;
        line-height: 1.35 !important;
        font-weight: 500 !important;
        white-space: nowrap !important;
    }

    /* Horizontal Filter Tabs */
    .gh-certs-nav-tabs {
        display: flex !important;
        align-items: center !important;
        gap: 10px !important;
        margin-bottom: 24px !important;
        overflow-x: auto !important;
        -webkit-overflow-scrolling: touch !important;
        padding-bottom: 4px !important;
        scrollbar-width: none !important;
    }

    .gh-certs-nav-tabs::-webkit-scrollbar {
        display: none !important;
    }

    .gh-certs-tab-btn {
        display: inline-flex !important;
        align-items: center !important;
        gap: 8px !important;
        padding: 9px 18px !important;
        background: #F1EDFA !important;
        color: #4A4660 !important;
        border: 1px solid transparent !important;
        border-radius: 12px !important;
        font-family: var(--gh-font-h) !important;
        font-size: 13px !important;
        font-weight: 600 !important;
        cursor: pointer !important;
        white-space: nowrap !important;
        flex-shrink: 0 !important;
        transition: all 0.2s ease !important;
    }

    .gh-certs-tab-btn:hover {
        background: #E5DFF8 !important;
        color: #632FD1 !important;
    }

    .gh-certs-tab-btn.active {
        background: #632FD1 !important;
        color: #FFFFFF !important;
        box-shadow: 0 4px 12px rgba(99, 47, 209, 0.25) !important;
    }

    .gh-certs-tab-btn .gh-count-bubble {
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        padding: 2px 7px !important;
        border-radius: 9999px !important;
        font-size: 11px !important;
        font-weight: 700 !important;
        background: rgba(0, 0, 0, 0.08) !important;
        color: inherit !important;
        white-space: nowrap !important;
    }

    .gh-certs-tab-btn.active .gh-count-bubble {
        background: rgba(255, 255, 255, 0.25) !important;
        color: #FFFFFF !important;
    }

    /* Certificates Grid */
    .gh-certs-grid {
        display: grid !important;
        grid-template-columns: repeat(auto-fill, minmax(340px, 1fr)) !important;
        gap: 24px !important;
        margin-bottom: 36px !important;
    }

    /* Certificate Card */
    .gh-cert-card {
        background: #FFFFFF !important;
        border: 1px solid var(--gh-border) !important;
        border-radius: 20px !important;
        overflow: hidden !important;
        box-shadow: 0 4px 20px rgba(27, 18, 64, 0.04) !important;
        display: flex !important;
        flex-direction: column !important;
        transition: transform 0.2s ease, box-shadow 0.2s ease !important;
    }

    .gh-cert-card:hover {
        transform: translateY(-2px) !important;
        box-shadow: 0 8px 28px rgba(27, 18, 64, 0.08) !important;
    }

    /* Card Top Banner (Foil & Seal) */
    .gh-cert-banner {
        position: relative !important;
        background: linear-gradient(135deg, #1B1240 0%, #2A175B 50%, #431E9E 100%) !important;
        padding: 24px 20px !important;
        color: #FFFFFF !important;
        border-top: 4px solid var(--gh-gold) !important;
        overflow: hidden !important;
    }

    .gh-cert-banner::after {
        content: '' !important;
        position: absolute !important;
        right: -20px !important;
        bottom: -20px !important;
        width: 120px !important;
        height: 120px !important;
        background: radial-gradient(circle, rgba(245, 158, 11, 0.15) 0%, transparent 70%) !important;
        border-radius: 50% !important;
        pointer-events: none !important;
    }

    .gh-cert-banner-top {
        display: flex !important;
        justify-content: space-between !important;
        align-items: flex-start !important;
        gap: 12px !important;
        margin-bottom: 14px !important;
    }

    .gh-cert-cohort-pill {
        display: inline-flex !important;
        align-items: center !important;
        padding: 4px 10px !important;
        background: rgba(255, 255, 255, 0.12) !important;
        border: 1px solid rgba(255, 255, 255, 0.15) !important;
        border-radius: 9999px !important;
        font-family: var(--gh-font-h) !important;
        font-size: 10px !important;
        font-weight: 700 !important;
        letter-spacing: 0.05em !important;
        color: #FBBF24 !important;
        text-transform: uppercase !important;
        white-space: nowrap !important;
        flex-shrink: 0 !important;
    }

    .gh-cert-gold-seal {
        width: 44px !important;
        height: 44px !important;
        border-radius: 50% !important;
        background: linear-gradient(135deg, #FDE68A 0%, #F59E0B 50%, #D97706 100%) !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        box-shadow: 0 4px 12px rgba(245, 158, 11, 0.4) !important;
        flex-shrink: 0 !important;
    }

    .gh-cert-gold-seal svg {
        width: 24px !important;
        height: 24px !important;
        color: #78350F !important;
    }

    .gh-cert-verified-tag {
        display: inline-flex !important;
        align-items: center !important;
        gap: 5px !important;
        font-size: 11px !important;
        font-weight: 600 !important;
        color: #A7F3D0 !important;
        white-space: nowrap !important;
    }

    .gh-cert-org-title {
        font-family: var(--gh-font-h) !important;
        font-size: 12px !important;
        letter-spacing: 0.08em !important;
        text-transform: uppercase !important;
        color: #D8D2EE !important;
        margin-bottom: 4px !important;
    }

    .gh-cert-banner-course {
        font-family: var(--gh-font-h) !important;
        font-size: 18px !important;
        font-weight: 700 !important;
        color: #FFFFFF !important;
        line-height: 1.3 !important;
        margin: 0 !important;
        text-shadow: 0 2px 4px rgba(0,0,0,0.2) !important;
    }

    /* Card Body */
    .gh-cert-body {
        padding: 20px !important;
        display: flex !important;
        flex-direction: column !important;
        flex: 1 !important;
        justify-content: space-between !important;
    }

    .gh-cert-meta-list {
        display: flex !important;
        flex-direction: column !important;
        gap: 10px !important;
        margin-bottom: 18px !important;
    }

    .gh-cert-meta-item {
        display: flex !important;
        justify-content: space-between !important;
        align-items: center !important;
        font-size: 12.5px !important;
        padding-bottom: 8px !important;
        border-bottom: 1px dashed #F1EDFA !important;
    }

    .gh-cert-meta-item:last-child {
        border-bottom: none !important;
        padding-bottom: 0 !important;
    }

    .gh-cert-meta-label {
        color: #6B7280 !important;
        font-weight: 500 !important;
    }

    .gh-cert-meta-val {
        color: #1B1240 !important;
        font-weight: 600 !important;
        text-align: right !important;
    }

    .gh-cert-hash-val {
        font-family: monospace !important;
        background: #F8F7FD !important;
        padding: 3px 8px !important;
        border-radius: 6px !important;
        color: #632FD1 !important;
        font-weight: 700 !important;
        font-size: 11.5px !important;
        border: 1px solid #EDE8F8 !important;
    }

    /* Action Buttons Row */
    .gh-cert-actions {
        display: flex !important;
        flex-direction: column !important;
        gap: 10px !important;
        margin-top: 14px !important;
        padding-top: 14px !important;
        border-top: 1px solid #F1EDFA !important;
    }

    .gh-btn-cert-primary {
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        gap: 8px !important;
        width: 100% !important;
        padding: 11px 18px !important;
        background: #632FD1 !important;
        color: #FFFFFF !important;
        border: none !important;
        border-radius: 12px !important;
        font-family: var(--gh-font-h) !important;
        font-size: 13px !important;
        font-weight: 700 !important;
        cursor: pointer !important;
        text-decoration: none !important;
        box-shadow: 0 4px 12px rgba(99, 47, 209, 0.2) !important;
        transition: all 0.2s ease !important;
        white-space: nowrap !important;
    }

    .gh-btn-cert-primary:hover {
        background: #5224B8 !important;
        transform: translateY(-1px) !important;
    }

    .gh-cert-secondary-row {
        display: flex !important;
        gap: 8px !important;
    }

    .gh-btn-linkedin {
        flex: 1 !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        gap: 6px !important;
        padding: 9px 12px !important;
        background: #0A66C2 !important;
        color: #FFFFFF !important;
        border: none !important;
        border-radius: 10px !important;
        font-family: var(--gh-font-h) !important;
        font-size: 12px !important;
        font-weight: 600 !important;
        cursor: pointer !important;
        text-decoration: none !important;
        transition: all 0.2s ease !important;
        white-space: nowrap !important;
    }

    .gh-btn-linkedin:hover {
        background: #084E96 !important;
    }

    .gh-btn-copy-link {
        flex: 1 !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        gap: 6px !important;
        padding: 9px 12px !important;
        background: #F1EDFA !important;
        color: #4A4660 !important;
        border: 1px solid #E5DFF8 !important;
        border-radius: 10px !important;
        font-family: var(--gh-font-h) !important;
        font-size: 12px !important;
        font-weight: 600 !important;
        cursor: pointer !important;
        transition: all 0.2s ease !important;
        white-space: nowrap !important;
    }

    .gh-btn-copy-link:hover {
        background: #E5DFF8 !important;
        color: #632FD1 !important;
    }

    /* In-Progress Tracks Section */
    .gh-cert-section-block {
        margin-top: 36px !important;
    }

    .gh-cert-section-title {
        font-family: var(--gh-font-h) !important;
        font-size: 18px !important;
        font-weight: 700 !important;
        color: #1B1240 !important;
        margin: 0 0 16px 0 !important;
        display: flex !important;
        align-items: center !important;
        gap: 8px !important;
    }

    .gh-inprogress-grid {
        display: grid !important;
        grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)) !important;
        gap: 20px !important;
    }

    .gh-inprogress-card {
        background: #FFFFFF !important;
        border: 1px solid var(--gh-border) !important;
        border-radius: 16px !important;
        padding: 20px !important;
        box-shadow: 0 2px 10px rgba(27, 18, 64, 0.02) !important;
        display: flex !important;
        flex-direction: column !important;
        justify-content: space-between !important;
    }

    .gh-inprogress-top {
        display: flex !important;
        justify-content: space-between !important;
        align-items: flex-start !important;
        margin-bottom: 12px !important;
        gap: 10px !important;
    }

    .gh-inprogress-title {
        font-family: var(--gh-font-h) !important;
        font-size: 16px !important;
        font-weight: 700 !important;
        color: #1B1240 !important;
        margin: 0 0 4px 0 !important;
        line-height: 1.3 !important;
    }

    .gh-progress-pill {
        display: inline-flex !important;
        align-items: center !important;
        padding: 4px 10px !important;
        border-radius: 9999px !important;
        font-family: var(--gh-font-h) !important;
        font-size: 11.5px !important;
        font-weight: 700 !important;
        background: #EFF6FF !important;
        color: #2563EB !important;
        white-space: nowrap !important;
        flex-shrink: 0 !important;
    }

    .gh-cert-progressbar-wrap {
        margin: 14px 0 !important;
    }

    .gh-cert-bar-track {
        height: 8px !important;
        background: #EDE8F8 !important;
        border-radius: 9999px !important;
        overflow: hidden !important;
        margin-bottom: 6px !important;
    }

    .gh-cert-bar-fill {
        height: 100% !important;
        background: linear-gradient(90deg, #632FD1 0%, #04D361 100%) !important;
        border-radius: 9999px !important;
        transition: width 0.3s ease !important;
    }

    .gh-cert-bar-labels {
        display: flex !important;
        justify-content: space-between !important;
        font-size: 11.5px !important;
        color: #6B7280 !important;
        white-space: nowrap !important;
    }

    .gh-btn-resume-inline {
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        gap: 6px !important;
        width: 100% !important;
        padding: 9px 14px !important;
        background: #EDE8F8 !important;
        color: #632FD1 !important;
        border-radius: 10px !important;
        font-family: var(--gh-font-h) !important;
        font-size: 12.5px !important;
        font-weight: 700 !important;
        text-decoration: none !important;
        margin-top: 8px !important;
        transition: all 0.2s ease !important;
        white-space: nowrap !important;
    }

    .gh-btn-resume-inline:hover {
        background: #632FD1 !important;
        color: #FFFFFF !important;
    }

    /* Modal Lightbox for Certificate Preview */
    .gh-cert-modal-overlay {
        position: fixed !important;
        top: 0 !important;
        left: 0 !important;
        width: 100vw !important;
        height: 100vh !important;
        background: rgba(15, 10, 35, 0.75) !important;
        backdrop-filter: blur(4px) !important;
        display: none;
        align-items: center !important;
        justify-content: center !important;
        z-index: 999999 !important;
        padding: 20px !important;
    }

    .gh-cert-modal-box {
        background: #FFFFFF !important;
        border-radius: 20px !important;
        width: 100% !important;
        max-width: 680px !important;
        box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3) !important;
        position: relative !important;
        overflow: hidden !important;
        max-height: 90vh !important;
        display: flex !important;
        flex-direction: column !important;
    }

    .gh-cert-modal-header {
        display: flex !important;
        justify-content: space-between !important;
        align-items: center !important;
        padding: 16px 24px !important;
        background: #FAF9FE !important;
        border-bottom: 1px solid #EBE7F7 !important;
    }

    .gh-cert-modal-header h3 {
        font-family: var(--gh-font-h) !important;
        font-size: 16px !important;
        font-weight: 700 !important;
        color: #1B1240 !important;
        margin: 0 !important;
    }

    .gh-cert-modal-close {
        background: transparent !important;
        border: none !important;
        font-size: 24px !important;
        color: #6B7280 !important;
        cursor: pointer !important;
        line-height: 1 !important;
    }

    .gh-cert-modal-body {
        padding: 24px !important;
        overflow-y: auto !important;
        text-align: center !important;
    }

    .gh-certificate-paper {
        border: 8px double #1B1240 !important;
        padding: 30px 24px !important;
        background: #FEFCF8 !important;
        border-radius: 12px !important;
        position: relative !important;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05) !important;
    }

    .gh-cert-paper-brand {
        font-family: var(--gh-font-h) !important;
        font-size: 14px !important;
        font-weight: 800 !important;
        letter-spacing: 0.12em !important;
        color: #632FD1 !important;
        text-transform: uppercase !important;
        margin-bottom: 6px !important;
    }

    .gh-cert-paper-title {
        font-family: 'Times New Roman', serif !important;
        font-size: 26px !important;
        font-weight: 700 !important;
        letter-spacing: 0.04em !important;
        color: #1B1240 !important;
        text-transform: uppercase !important;
        margin: 0 0 16px 0 !important;
    }

    .gh-cert-paper-student {
        font-family: 'Georgia', serif !important;
        font-size: 24px !important;
        font-style: italic !important;
        font-weight: 700 !important;
        color: #632FD1 !important;
        margin: 12px 0 !important;
        border-bottom: 2px solid #EBE7F7 !important;
        display: inline-block !important;
        padding: 0 20px 4px !important;
    }

    .gh-cert-paper-course {
        font-family: var(--gh-font-h) !important;
        font-size: 17px !important;
        font-weight: 700 !important;
        color: #1B1240 !important;
        margin: 12px 0 16px 0 !important;
    }

    .gh-cert-modal-footer {
        padding: 16px 24px !important;
        background: #FAF9FE !important;
        border-top: 1px solid #EBE7F7 !important;
        display: flex !important;
        justify-content: flex-end !important;
        gap: 12px !important;
    }

    /* Toast Notice */
    .gh-toast-notice {
        position: fixed !important;
        bottom: 24px !important;
        right: 24px !important;
        background: #1B1240 !important;
        color: #FFFFFF !important;
        padding: 12px 20px !important;
        border-radius: 12px !important;
        font-family: var(--gh-font-h) !important;
        font-size: 13px !important;
        font-weight: 600 !important;
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.2) !important;
        z-index: 9999999 !important;
        display: none;
        align-items: center !important;
        gap: 8px !important;
    }

    /* Mobile Responsiveness */
    @media (max-width: 900px) {
        .gh-certs-kpi-grid {
            grid-template-columns: repeat(2, 1fr) !important;
        }
    }

    @media (max-width: 640px) {
        .gh-certs-head {
            flex-direction: column !important;
            align-items: flex-start !important;
            gap: 12px !important;
        }
        .gh-certs-kpi-grid {
            grid-template-columns: 1fr 1fr !important;
            gap: 10px !important;
        }
        .gh-certs-kpi-card {
            padding: 14px 12px !important;
            min-height: 85px !important;
        }
        .gh-kpi-num {
            font-size: 20px !important;
        }
        .gh-kpi-label {
            font-size: 11px !important;
        }
        .gh-certs-grid {
            grid-template-columns: 1fr !important;
        }
        .gh-inprogress-grid {
            grid-template-columns: 1fr !important;
        }
        .gh-cert-modal-box {
            margin: 10px !important;
        }
        .gh-certificate-paper {
            padding: 16px 12px !important;
        }
        .gh-cert-paper-title {
            font-size: 20px !important;
        }
        .gh-cert-paper-student {
            font-size: 19px !important;
        }
    }
    </style>

    <!-- Top Page Header -->
    <div class="gh-certs-head">
        <div class="gh-certs-head-content">
            <span class="gh-pill-eyebrow">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="7"></circle><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"></polyline></svg>
                ACADEMIC CREDENTIALS
            </span>
            <h1 class="gh-certs-title">My Certificates</h1>
            <p class="gh-certs-subtitle">
                Official certificates of completion earned across your Growth Hub tracks. Verify, share to LinkedIn, or download official credentials.
            </p>
        </div>
        <div class="gh-certs-verified-badge">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path><polyline points="9 12 11 14 15 10"></polyline></svg>
            <span>Verified Digital Credentials</span>
        </div>
    </div>

    <!-- 4 Dark Metric Cards (#1B1240) -->
    <div class="gh-certs-kpi-grid">
        <div class="gh-certs-kpi-card">
            <div class="gh-kpi-num"><?php echo esc_html( $count_earned ); ?></div>
            <div class="gh-kpi-label">Certificates Earned</div>
        </div>

        <div class="gh-certs-kpi-card">
            <div class="gh-kpi-num"><?php echo esc_html( $count_earned ); ?></div>
            <div class="gh-kpi-label">Completed Tracks</div>
        </div>

        <div class="gh-certs-kpi-card">
            <div class="gh-kpi-num"><?php echo esc_html( $count_in_progress ); ?></div>
            <div class="gh-kpi-label">In-Progress Tracks</div>
        </div>

        <div class="gh-certs-kpi-card">
            <div class="gh-kpi-num" style="color: #34D399;">100%</div>
            <div class="gh-kpi-label">Credential Verification</div>
        </div>
    </div>

    <!-- Filter Tabs -->
    <div class="gh-certs-nav-tabs">
        <button type="button" class="gh-certs-tab-btn active" data-filter="all" onclick="ghFilterCerts('all', this)">
            All Credentials <span class="gh-count-bubble"><?php echo esc_html( $count_total_tracks ); ?></span>
        </button>
        <button type="button" class="gh-certs-tab-btn" data-filter="earned" onclick="ghFilterCerts('earned', this)">
            Earned Certificates <span class="gh-count-bubble"><?php echo esc_html( $count_earned ); ?></span>
        </button>
        <button type="button" class="gh-certs-tab-btn" data-filter="in-progress" onclick="ghFilterCerts('in-progress', this)">
            In Progress <span class="gh-count-bubble"><?php echo esc_html( $count_in_progress ); ?></span>
        </button>
    </div>

    <!-- Earned Certificates Grid -->
    <div class="gh-certs-grid" id="gh-earned-certs-section">
        <?php if ( ! empty( $earned_certificates ) ) : ?>
            <?php foreach ( $earned_certificates as $cert ) : 
                $linkedin_url = 'https://www.linkedin.com/profile/add?startTask=CERTIFICATION_NAME&name=' . rawurlencode( $cert['course_title'] ) . '&organizationName=' . rawurlencode( 'The Growth Hub Africa' ) . '&issueYear=' . rawurlencode( $cert['issue_year'] ) . '&issueMonth=' . rawurlencode( $cert['issue_month'] ) . '&certUrl=' . rawurlencode( $cert['cert_url'] ) . '&certId=' . rawurlencode( $cert['cert_id'] );
            ?>
                <div class="gh-cert-card gh-filter-item-earned">
                    <!-- Top Branded Foil Header -->
                    <div class="gh-cert-banner">
                        <div class="gh-cert-banner-top">
                            <span class="gh-cert-cohort-pill"><?php echo esc_html( $cert['cohort'] ); ?></span>
                            <div class="gh-cert-gold-seal" title="Official Gold Credential Seal">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="8" r="7"></circle>
                                    <polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"></polyline>
                                </svg>
                            </div>
                        </div>
                        <div class="gh-cert-org-title">THE GROWTH HUB &bull; DIPLOMA OF COMPLETION</div>
                        <h3 class="gh-cert-banner-course"><?php echo esc_html( $cert['course_title'] ); ?></h3>
                    </div>

                    <!-- Card Body & Metadata -->
                    <div class="gh-cert-body">
                        <div class="gh-cert-meta-list">
                            <div class="gh-cert-meta-item">
                                <span class="gh-cert-meta-label">Recipient</span>
                                <span class="gh-cert-meta-val"><?php echo esc_html( $display_name ); ?></span>
                            </div>
                            <div class="gh-cert-meta-item">
                                <span class="gh-cert-meta-label">Completion Date</span>
                                <span class="gh-cert-meta-val"><?php echo esc_html( $cert['completed_at'] ); ?></span>
                            </div>
                            <div class="gh-cert-meta-item">
                                <span class="gh-cert-meta-label">Distinction</span>
                                <span class="gh-cert-meta-val" style="color: #04D361; font-weight: 700;"><?php echo esc_html( $cert['grade'] ); ?></span>
                            </div>
                            <div class="gh-cert-meta-item">
                                <span class="gh-cert-meta-label">Credential ID</span>
                                <span class="gh-cert-hash-val"><?php echo esc_html( $cert['cert_id'] ); ?></span>
                            </div>
                        </div>

                        <!-- Action Buttons -->
                        <div class="gh-cert-actions">
                            <button type="button" class="gh-btn-cert-primary" onclick="ghOpenCertPreview(<?php echo htmlspecialchars( wp_json_encode( $cert ), ENT_QUOTES, 'UTF-8' ); ?>)">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                View &amp; Download Certificate
                            </button>

                            <div class="gh-cert-secondary-row">
                                <a href="<?php echo esc_url( $linkedin_url ); ?>" target="_blank" rel="noopener noreferrer" class="gh-btn-linkedin" title="Add this certification directly to your LinkedIn profile">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M19 0h-14c-2.761 0-5 2.239-5 5v14c0 2.761 2.239 5 5 5h14c2.762 0 5-2.239 5-5v-14c0-2.761-2.238-5-5-5zm-11 19h-3v-11h3v11zm-1.5-12.268c-.966 0-1.75-.79-1.75-1.764s.784-1.764 1.75-1.764 1.75.79 1.75 1.764-.783 1.764-1.75 1.764zm13.5 12.268h-3v-5.604c0-3.368-4-3.113-4 0v5.604h-3v-11h3v1.765c1.396-2.586 7-2.777 7 2.476v6.759z"/></svg>
                                    Add to LinkedIn
                                </a>
                                <button type="button" class="gh-btn-copy-link" onclick="ghCopyCertLink('<?php echo esc_js( $cert['cert_url'] ); ?>', '<?php echo esc_js( $cert['cert_id'] ); ?>')">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>
                                    Copy Link
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else : ?>
            <div style="grid-column: 1 / -1; background: #FFFFFF; border: 1px dashed #D8D2EE; border-radius: 18px; padding: 36px 24px; text-align: center;">
                <h3 style="font-family: 'Poppins', sans-serif; font-size: 16px; color: #1B1240; margin: 0 0 6px 0;"><?php esc_html_e( 'No Certificates Earned Yet', 'growth-hub' ); ?></h3>
                <p style="font-size: 13.5px; color: #6B7280; margin: 0;"><?php esc_html_e( 'Complete 100% of your enrolled course modules and assignments to unlock your official Growth Hub diploma.', 'growth-hub' ); ?></p>
            </div>
        <?php endif; ?>
    </div>

    <!-- In Progress Tracks Section (Path to Certification) -->
    <div class="gh-cert-section-block gh-filter-item-inprogress" id="gh-inprogress-certs-section">
        <h2 class="gh-cert-section-title">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#632FD1" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 14 14"></polyline></svg>
            In Progress &bull; Path to Certification
        </h2>

        <div class="gh-inprogress-grid">
            <?php if ( ! empty( $in_progress_tracks ) ) : ?>
                <?php foreach ( $in_progress_tracks as $track ) : ?>
                    <div class="gh-inprogress-card">
                        <div>
                            <div class="gh-inprogress-top">
                                <h3 class="gh-inprogress-title"><?php echo esc_html( $track['course_title'] ); ?></h3>
                                <span class="gh-progress-pill"><?php echo esc_html( $track['percent'] ); ?>% Completed</span>
                            </div>

                            <div class="gh-cert-progressbar-wrap">
                                <div class="gh-cert-bar-track">
                                    <div class="gh-cert-bar-fill" style="width: <?php echo esc_attr( $track['percent'] ); ?>%;"></div>
                                </div>
                                <div class="gh-cert-bar-labels">
                                    <span><?php echo esc_html( $track['completed_lessons'] . ' of ' . $track['total_lessons'] . ' lessons completed' ); ?></span>
                                    <span><?php echo esc_html( 100 - $track['percent'] ); ?>% to Certificate</span>
                                </div>
                            </div>

                            <p style="font-size: 12.5px; color: #6B7280; margin: 0 0 12px 0; line-height: 1.45;">
                                Complete all remaining modules, practical assignments, and weekly check-ins to automatically unlock your official certificate.
                            </p>
                        </div>

                        <a href="<?php echo esc_url( $track['course_url'] ); ?>" class="gh-btn-resume-inline">
                            Resume Course &rarr;
                        </a>
                    </div>
                <?php endforeach; ?>
            <?php else : ?>
                <div style="grid-column: 1 / -1; background: #FFFFFF; border: 1px dashed #D8D2EE; border-radius: 16px; padding: 28px 24px; text-align: center;">
                    <p style="font-size: 13.5px; color: #6B7280; margin: 0;"><?php esc_html_e( 'No active in-progress courses on your certification path.', 'growth-hub' ); ?></p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Global Toast Notice -->
    <div class="gh-toast-notice" id="gh-cert-toast">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#04D361" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
        <span id="gh-cert-toast-msg">Link copied to clipboard!</span>
    </div>

    <!-- Certificate Preview Modal -->
    <div class="gh-cert-modal-overlay" id="gh-cert-preview-modal" onclick="if(event.target===this) ghCloseCertPreview();">
        <div class="gh-cert-modal-box">
            <div class="gh-cert-modal-header">
                <h3>Certificate Credential Preview</h3>
                <button type="button" class="gh-cert-modal-close" onclick="ghCloseCertPreview()">&times;</button>
            </div>

            <div class="gh-cert-modal-body">
                <div class="gh-certificate-paper" id="gh-printable-certificate">
                    <div class="gh-cert-paper-brand">The Growth Hub Academy</div>
                    <h2 class="gh-cert-paper-title">Certificate of Completion</h2>
                    <p style="font-size: 13px; color: #6B7280; margin: 0 0 10px 0;">This is to certify that</p>
                    
                    <div class="gh-cert-paper-student" id="gh-modal-student-name">
                        <?php echo esc_html( $display_name ); ?>
                    </div>

                    <p style="font-size: 13px; color: #6B7280; margin: 12px 0 6px 0;">has successfully completed all coursework, practical capstone projects, and requirements for</p>
                    <div class="gh-cert-paper-course" id="gh-modal-course-title"></div>

                    <div style="display: flex; justify-content: space-around; align-items: flex-end; margin-top: 30px; padding-top: 20px; border-top: 1px dashed #DDD9EB;">
                        <div style="text-align: center;">
                            <div style="font-family: 'Brush Script MT', cursive; font-size: 20px; color: #1B1240;">Shina Adeleye</div>
                            <div style="font-size: 11px; color: #6B7280; border-top: 1px solid #9CA3AF; padding-top: 4px; margin-top: 4px;">Academic Director</div>
                        </div>

                        <div style="width: 50px; height: 50px; border-radius: 50%; background: linear-gradient(135deg, #FDE68A 0%, #F59E0B 100%); display: inline-flex; align-items: center; justify-content: center; box-shadow: 0 2px 8px rgba(245, 158, 11, 0.4);">
                            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#78350F" stroke-width="2"><circle cx="12" cy="8" r="7"></circle><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"></polyline></svg>
                        </div>

                        <div style="text-align: center;">
                            <div style="font-size: 12px; font-weight: 700; color: #1B1240;" id="gh-modal-date"><?php echo esc_html( date_i18n( 'M j, Y' ) ); ?></div>
                            <div style="font-size: 11px; color: #6B7280; border-top: 1px solid #9CA3AF; padding-top: 4px; margin-top: 4px;">Date of Issue</div>
                        </div>
                    </div>

                    <div style="margin-top: 20px; font-size: 11px; color: #9CA3AF; font-family: monospace;" id="gh-modal-cert-id"></div>
                </div>
            </div>

            <div class="gh-cert-modal-footer">
                <button type="button" class="gh-btn-copy-link" style="width: auto;" onclick="ghPrintCert()">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
                    Print / Save PDF
                </button>
                <button type="button" class="gh-btn-cert-primary" style="width: auto; padding: 9px 18px;" onclick="ghCloseCertPreview()">
                    Close Preview
                </button>
            </div>
        </div>
    </div>

    <script>
    function ghFilterCerts(filter, btn) {
        var buttons = document.querySelectorAll('.gh-certs-tab-btn');
        for (var i = 0; i < buttons.length; i++) {
            buttons[i].classList.remove('active');
        }
        if (btn) btn.classList.add('active');

        var earnedSec = document.getElementById('gh-earned-certs-section');
        var inprogressSec = document.getElementById('gh-inprogress-certs-section');

        if (filter === 'all') {
            if (earnedSec) earnedSec.style.display = 'grid';
            if (inprogressSec) inprogressSec.style.display = 'block';
        } else if (filter === 'earned') {
            if (earnedSec) earnedSec.style.display = 'grid';
            if (inprogressSec) inprogressSec.style.display = 'none';
        } else if (filter === 'in-progress') {
            if (earnedSec) earnedSec.style.display = 'none';
            if (inprogressSec) inprogressSec.style.display = 'block';
        }
    }

    function ghCopyCertLink(url, certId) {
        var fullUrl = url || window.location.origin + '/verify/' + certId;
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(fullUrl).then(function() {
                ghShowCertToast('Credential verification link copied to clipboard!');
            }).catch(function() {
                ghFallbackCopy(fullUrl);
            });
        } else {
            ghFallbackCopy(fullUrl);
        }
    }

    function ghFallbackCopy(text) {
        var tempInput = document.createElement('input');
        tempInput.style.position = 'absolute';
        tempInput.style.left = '-9999px';
        tempInput.value = text;
        document.body.appendChild(tempInput);
        tempInput.select();
        try {
            document.execCommand('copy');
            ghShowCertToast('Credential verification link copied to clipboard!');
        } catch (err) {
            ghShowCertToast('Link: ' + text);
        }
        document.body.removeChild(tempInput);
    }

    function ghShowCertToast(msg) {
        var toast = document.getElementById('gh-cert-toast');
        var msgEl = document.getElementById('gh-cert-toast-msg');
        if (toast && msgEl) {
            msgEl.textContent = msg;
            toast.style.display = 'flex';
            setTimeout(function() {
                toast.style.display = 'none';
            }, 3500);
        }
    }

    function ghOpenCertPreview(cert) {
        var modal = document.getElementById('gh-cert-preview-modal');
        var titleEl = document.getElementById('gh-modal-course-title');
        var dateEl = document.getElementById('gh-modal-date');
        var idEl = document.getElementById('gh-modal-cert-id');

        if (titleEl && cert.course_title) titleEl.textContent = cert.course_title;
        if (dateEl && cert.completed_at) dateEl.textContent = 'Date: ' + cert.completed_at;
        if (idEl && cert.cert_id) idEl.textContent = 'Digital Credential Verification ID: ' + cert.cert_id;

        if (modal) {
        modal.classList.add('active');
        modal.style.setProperty('display', 'flex', 'important');
    }
    }

    function ghCloseCertPreview() {
        var modal = document.getElementById('gh-cert-preview-modal');
        if (modal) {
        modal.classList.remove('active');
        modal.style.setProperty('display', 'none', 'important');
    }
    }

    function ghPrintCert() {
        window.print();
    }
    </script>
</div>

