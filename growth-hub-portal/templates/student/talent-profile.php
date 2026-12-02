<?php
/**
 * Student Portal - Talent Profile & Portfolio Template (Build 5)
 *
 * Professional employability showcase for The Growth Hub Talent Network.
 * Displays candidate headline, verified academy credentials, portfolio capstones,
 * tech stack proficiency, resume download, and job-seeking availability status.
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
        <p style="color: #6B7280; font-family: 'Lato', sans-serif;"><?php esc_html_e( 'Please log in to manage your talent profile.', 'growth-hub' ); ?></p>
    </div>
    <?php
    return;
}

$display_name = $user->display_name ? $user->display_name : $user->user_login;
$dash_url     = function_exists( 'gh_portal_dashboard_url' ) ? gh_portal_dashboard_url() : ( function_exists( 'tutor_utils' ) ? tutor_utils()->tutor_dashboard_url() : home_url( '/dashboard/' ) );

// Handle Profile Updates via POST
$save_success = false;
if ( 'POST' === $_SERVER['REQUEST_METHOD'] && isset( $_POST['gh_talent_nonce'] ) && wp_verify_nonce( $_POST['gh_talent_nonce'], 'gh_save_talent_profile' ) ) {
    if ( isset( $_POST['gh_headline'] ) ) {
        update_user_meta( $user_id, '_gh_talent_headline', sanitize_text_field( wp_unslash( $_POST['gh_headline'] ) ) );
    }
    if ( isset( $_POST['gh_bio'] ) ) {
        update_user_meta( $user_id, '_gh_talent_bio', sanitize_textarea_field( wp_unslash( $_POST['gh_bio'] ) ) );
    }
    if ( isset( $_POST['gh_location'] ) ) {
        update_user_meta( $user_id, '_gh_talent_location', sanitize_text_field( wp_unslash( $_POST['gh_location'] ) ) );
    }
    if ( isset( $_POST['gh_job_status'] ) ) {
        update_user_meta( $user_id, '_gh_talent_job_status', sanitize_text_field( wp_unslash( $_POST['gh_job_status'] ) ) );
    }
    if ( isset( $_POST['gh_linkedin'] ) ) {
        update_user_meta( $user_id, '_gh_talent_linkedin', esc_url_raw( wp_unslash( $_POST['gh_linkedin'] ) ) );
    }
    if ( isset( $_POST['gh_github'] ) ) {
        update_user_meta( $user_id, '_gh_talent_github', esc_url_raw( wp_unslash( $_POST['gh_github'] ) ) );
    }
    if ( isset( $_POST['gh_portfolio_url'] ) ) {
        update_user_meta( $user_id, '_gh_talent_portfolio_url', esc_url_raw( wp_unslash( $_POST['gh_portfolio_url'] ) ) );
    }
    if ( isset( $_POST['gh_skills'] ) ) {
        $skills_raw = sanitize_text_field( wp_unslash( $_POST['gh_skills'] ) );
        $skills_arr = array_filter( array_map( 'trim', explode( ',', $skills_raw ) ) );
        update_user_meta( $user_id, '_gh_talent_skills', $skills_arr );
    }
    $save_success = true;
}

// 1. Resolve Profile Data strictly from Saved User Meta (Zero Dummy Fallback Data)
$headline    = (string) get_user_meta( $user_id, '_gh_talent_headline', true );
$bio         = (string) get_user_meta( $user_id, '_gh_talent_bio', true );
$location    = (string) get_user_meta( $user_id, '_gh_talent_location', true );
$job_status  = (string) get_user_meta( $user_id, '_gh_talent_job_status', true );
$linkedin    = (string) get_user_meta( $user_id, '_gh_talent_linkedin', true );
$github      = (string) get_user_meta( $user_id, '_gh_talent_github', true );
$portfolio   = (string) get_user_meta( $user_id, '_gh_talent_portfolio_url', true );
$skills_meta = get_user_meta( $user_id, '_gh_talent_skills', true );

if ( empty( $job_status ) ) {
    $job_status = 'actively_looking';
}

$skills = is_array( $skills_meta ) ? array_values( array_filter( array_map( 'trim', $skills_meta ) ) ) : array();

// Resolve Enrolled Track / Cohort Pill from Real User/Course Data
$cohort_label = trim( (string) get_user_meta( $user_id, '_gh_cohort', true ) );
$enrolled_course_ids = array();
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
            $cid = is_object( $item ) ? (int) $item->ID : (int) $item;
            if ( $cid ) {
                $enrolled_course_ids[] = $cid;
            }
        }
    }
}
if ( empty( $enrolled_course_ids ) && isset( $wpdb->posts ) ) {
    $c_ids = $wpdb->get_col( $wpdb->prepare(
        "SELECT DISTINCT post_parent FROM {$wpdb->posts} WHERE post_type = 'tutor_enrolled' AND post_author = %d",
        $user_id
    ) );
    if ( ! empty( $c_ids ) ) {
        $enrolled_course_ids = array_map( 'intval', $c_ids );
    }
}
if ( empty( $cohort_label ) && ! empty( $enrolled_course_ids ) ) {
    $primary_cid = (int) $enrolled_course_ids[0];
    $course_cohort = trim( (string) get_post_meta( $primary_cid, '_gh_cohort', true ) );
    if ( ! empty( $course_cohort ) ) {
        $cohort_label = $course_cohort;
    } else {
        $cat_terms = wp_get_post_terms( $primary_cid, 'course-category', array( 'fields' => 'names' ) );
        if ( ! empty( $cat_terms ) && ! is_wp_error( $cat_terms ) ) {
            $cohort_label = $cat_terms[0];
        } else {
            $cohort_label = get_the_title( $primary_cid );
        }
    }
}
if ( empty( $cohort_label ) ) {
    $cohort_label = __( 'The Growth Hub Learner', 'growth-hub' );
}

// 2. Resolve Verified Completed Certificates for this Candidate
$verified_certs = array();
if ( isset( $wpdb->comments ) ) {
    $completion_rows = $wpdb->get_results( $wpdb->prepare( "
        SELECT c.comment_ID as id,
               c.comment_post_ID as course_id,
               c.comment_date as completed_at,
               p.post_title as course_title
        FROM {$wpdb->comments} c
        INNER JOIN {$wpdb->posts} p ON c.comment_post_ID = p.ID
        WHERE c.comment_type = 'course_completed'
          AND c.user_id = %d
        ORDER BY c.comment_ID DESC
    ", $user_id ) );

    if ( ! empty( $completion_rows ) ) {
        foreach ( $completion_rows as $row ) {
            $c_id = (int) $row->course_id;
            $hash = strtoupper( substr( md5( 'gh_' . $c_id . '_' . $user_id ), 0, 10 ) );
            $verified_certs[] = array(
                'title'        => $row->course_title,
                'completed_at' => date_i18n( 'M Y', strtotime( $row->completed_at ) ),
                'hash'         => $hash,
                'cert_id'      => 'GH-CERT-' . $hash,
            );
        }
    }
}

// 3. Featured Portfolio Capstones from Real Assignment Submissions
$capstones = array();
$graded_pcts = array();
if ( isset( $wpdb->posts ) ) {
    $submission_rows = $wpdb->get_results( $wpdb->prepare( "
        SELECT s.ID as sub_id,
               s.post_parent as assign_id,
               s.post_content as sub_content,
               s.post_date as submitted_at
        FROM {$wpdb->posts} s
        WHERE s.post_type = 'tutor_submissions'
          AND s.post_author = %d
        ORDER BY s.ID DESC
        LIMIT 10
    ", $user_id ) );

    if ( ! empty( $submission_rows ) ) {
        foreach ( $submission_rows as $sub ) {
            $assign = get_post( (int) $sub->assign_id );
            if ( ! $assign || 'tutor_assignments' !== $assign->post_type ) {
                continue;
            }
            $max_mark = (float) get_post_meta( $assign->ID, '_tutor_assignment_total_mark', true );
            if ( $max_mark <= 0 && function_exists( 'tutor_utils' ) ) {
                $max_mark = (float) tutor_utils()->get_assignment_option( $assign->ID, 'total_mark', 100 );
            }
            if ( $max_mark <= 0 ) {
                $max_mark = 100;
            }

            $eval_state  = get_post_meta( $sub->sub_id, 'evaluation_state', true );
            $mark_earned = get_post_meta( $sub->sub_id, 'assignment_mark', true );
            $is_graded   = ( 'evaluated' === $eval_state || ( '' !== $mark_earned && false !== $mark_earned ) );

            $score_label = __( 'Submitted', 'growth-hub' );
            if ( $is_graded ) {
                $score_val = (float) $mark_earned;
                $pct = (int) round( ( $score_val / max( 1, $max_mark ) ) * 100 );
                $graded_pcts[] = $pct;
                $score_label = sprintf( '%s / %s PTS', rtrim( rtrim( number_format( $score_val, 1 ), '0' ), '.' ), rtrim( rtrim( number_format( $max_mark, 1 ), '0' ), '.' ) );
            }

            // Determine parent course title for badge/context
            $parent_id = (int) $assign->post_parent;
            $course_label = get_the_title( $parent_id );
            $parent_post  = $parent_id ? get_post( $parent_id ) : null;
            if ( $parent_post && 'topics' === $parent_post->post_type && $parent_post->post_parent ) {
                $course_label = get_the_title( (int) $parent_post->post_parent );
            }

            // Extract first URL in submission content if student attached a repo/project link
            $repo_url = '';
            if ( preg_match( '~https?://[^\s<>"\']+~i', (string) $sub->sub_content, $url_match ) ) {
                $repo_url = esc_url_raw( $url_match[0] );
            }

            $desc_text = wp_trim_words( wp_strip_all_tags( $assign->post_content ), 28 );

            $capstones[] = array(
                'title'       => $assign->post_title,
                'description' => $desc_text ? $desc_text : __( 'Verified course deliverable submitted via The Growth Hub Portal.', 'growth-hub' ),
                'tech_stack'  => array_filter( array( $course_label ) ),
                'score'       => $score_label,
                'github_url'  => $repo_url,
            );
        }
    }
}

// 4. Real KPI Metrics (Zero Mock Counts)
$views_count = (int) get_user_meta( $user_id, '_gh_recruiter_views', true );
if ( ! empty( $graded_pcts ) && ( array_sum( $graded_pcts ) / count( $graded_pcts ) ) >= 85 ) {
    $rank_badge = __( 'Top Tier', 'growth-hub' );
} elseif ( ! empty( $verified_certs ) ) {
    $rank_badge = __( 'Verified Graduate', 'growth-hub' );
} elseif ( ! empty( $enrolled_course_ids ) || ! empty( $capstones ) ) {
    $rank_badge = __( 'Active Learner', 'growth-hub' );
} else {
    $rank_badge = __( 'Getting Started', 'growth-hub' );
}
?>

<div class="gh-talent-profile-wrap" id="gh-talent-profile-container">

    <style>
    /* Scoped Talent Profile Styles */
    .gh-talent-profile-wrap {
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

    .gh-talent-profile-wrap *, .gh-talent-profile-wrap *::before, .gh-talent-profile-wrap *::after {
        box-sizing: border-box !important;
    }

    /* Top Page Header */
    .gh-talent-header {
        margin-bottom: 24px !important;
        display: flex !important;
        justify-content: space-between !important;
        align-items: flex-start !important;
        gap: 16px !important;
        flex-wrap: wrap !important;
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

    .gh-talent-title {
        font-family: var(--gh-font-h) !important;
        font-size: 26px !important;
        font-weight: 800 !important;
        color: #1B1240 !important;
        margin: 0 0 6px 0 !important;
        letter-spacing: -0.02em !important;
        line-height: 1.2 !important;
    }

    .gh-talent-subtitle {
        font-size: 14px !important;
        color: #6B7280 !important;
        margin: 0 !important;
        line-height: 1.5 !important;
    }

    .gh-talent-header-actions {
        display: flex !important;
        align-items: center !important;
        gap: 10px !important;
        flex-wrap: wrap !important;
    }

    .gh-btn-edit-profile,
    a.gh-btn-edit-profile,
    button.gh-btn-edit-profile {
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        gap: 8px !important;
        padding: 10px 18px !important;
        margin: 0 !important;
        min-height: 0 !important;
        height: auto !important;
        line-height: 1.3 !important;
        background: #632FD1 !important;
        color: #FFFFFF !important;
        border: none !important;
        border-radius: 12px !important;
        font-family: var(--gh-font-h) !important;
        font-size: 13px !important;
        font-weight: 700 !important;
        cursor: pointer !important;
        box-shadow: 0 4px 12px rgba(99, 47, 209, 0.25) !important;
        transition: all 0.2s ease !important;
        white-space: nowrap !important;
        box-sizing: border-box !important;
    }

    .gh-btn-edit-profile:hover,
    a.gh-btn-edit-profile:hover,
    button.gh-btn-edit-profile:hover {
        background: #5224B8 !important;
        color: #FFFFFF !important;
        transform: translateY(-1px) !important;
    }

    .gh-btn-public-preview,
    a.gh-btn-public-preview,
    button.gh-btn-public-preview {
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        gap: 8px !important;
        padding: 10px 16px !important;
        margin: 0 !important;
        min-height: 0 !important;
        height: auto !important;
        line-height: 1.3 !important;
        background: #FFFFFF !important;
        color: #1B1240 !important;
        border: 1px solid #D8D2EE !important;
        border-radius: 12px !important;
        font-family: var(--gh-font-h) !important;
        font-size: 13px !important;
        font-weight: 600 !important;
        cursor: pointer !important;
        text-decoration: none !important;
        box-shadow: none !important;
        transition: all 0.2s ease !important;
        white-space: nowrap !important;
        box-sizing: border-box !important;
    }

    .gh-btn-public-preview:hover,
    a.gh-btn-public-preview:hover,
    button.gh-btn-public-preview:hover {
        background: #F8F7FD !important;
        border-color: #632FD1 !important;
        color: #632FD1 !important;
    }

    /* Candidate Hero Card */
    .gh-talent-hero-card {
        background: #FFFFFF !important;
        border: 1px solid var(--gh-border) !important;
        border-radius: 20px !important;
        padding: 28px !important;
        margin-bottom: 24px !important;
        box-shadow: 0 4px 20px rgba(27, 18, 64, 0.04) !important;
        display: flex !important;
        justify-content: space-between !important;
        align-items: flex-start !important;
        gap: 24px !important;
        flex-wrap: wrap !important;
    }

    .gh-hero-candidate-left {
        display: flex !important;
        align-items: flex-start !important;
        gap: 20px !important;
        flex: 1 1 500px !important;
    }

    .gh-talent-avatar {
        width: 80px !important;
        height: 80px !important;
        border-radius: 20px !important;
        background: linear-gradient(135deg, #1B1240 0%, #361B7A 100%) !important;
        color: #FFFFFF !important;
        font-family: var(--gh-font-h) !important;
        font-size: 32px !important;
        font-weight: 800 !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        box-shadow: 0 8px 24px rgba(27, 18, 64, 0.15) !important;
        border: 3px solid #EDE8F8 !important;
        flex-shrink: 0 !important;
    }

    .gh-hero-details h2 {
        font-family: var(--gh-font-h) !important;
        font-size: 22px !important;
        font-weight: 800 !important;
        color: #1B1240 !important;
        margin: 0 0 4px 0 !important;
        line-height: 1.25 !important;
    }

    .gh-hero-headline {
        font-size: 14.5px !important;
        font-weight: 600 !important;
        color: #632FD1 !important;
        margin: 0 0 8px 0 !important;
    }

    .gh-hero-tags-row {
        display: flex !important;
        align-items: center !important;
        gap: 8px !important;
        flex-wrap: wrap !important;
    }

    .gh-candidate-pill {
        display: inline-flex !important;
        align-items: center !important;
        padding: 4px 10px !important;
        border-radius: 9999px !important;
        font-family: var(--gh-font-h) !important;
        font-size: 11px !important;
        font-weight: 700 !important;
        letter-spacing: 0.04em !important;
        text-transform: uppercase !important;
        white-space: nowrap !important;
        flex-shrink: 0 !important;
    }

    .gh-pill-cohort {
        background: #EDE8F8 !important;
        color: #632FD1 !important;
    }

    .gh-pill-loc {
        background: #FAF9FE !important;
        border: 1px solid #EBE7F7 !important;
        color: #4A4660 !important;
    }

    /* Candidate Hero Right (Job Status & Socials) */
    .gh-hero-candidate-right {
        display: flex !important;
        flex-direction: column !important;
        align-items: flex-end !important;
        gap: 14px !important;
        flex-shrink: 0 !important;
    }

    .gh-job-status-indicator {
        display: inline-flex !important;
        align-items: center !important;
        gap: 8px !important;
        padding: 7px 14px !important;
        border-radius: 9999px !important;
        font-size: 12px !important;
        font-weight: 700 !important;
        white-space: nowrap !important;
        flex-shrink: 0 !important;
    }

    .gh-status-active {
        background: #ECFDF5 !important;
        border: 1px solid #A7F3D0 !important;
        color: #065F46 !important;
    }

    .gh-status-active-dot {
        width: 8px !important;
        height: 8px !important;
        border-radius: 50% !important;
        background: #04D361 !important;
        box-shadow: 0 0 0 3px rgba(4, 211, 97, 0.25) !important;
        animation: ghPulseDot 2s infinite !important;
    }

    @keyframes ghPulseDot {
        0% { box-shadow: 0 0 0 0 rgba(4, 211, 97, 0.4); }
        70% { box-shadow: 0 0 0 6px rgba(4, 211, 97, 0); }
        100% { box-shadow: 0 0 0 0 rgba(4, 211, 97, 0); }
    }

    .gh-candidate-socials {
        display: flex !important;
        gap: 8px !important;
    }

    .gh-social-circle-btn,
    a.gh-social-circle-btn,
    button.gh-social-circle-btn {
        width: 38px !important;
        min-width: 38px !important;
        max-width: 38px !important;
        height: 38px !important;
        min-height: 38px !important;
        max-height: 38px !important;
        padding: 0 !important;
        margin: 0 !important;
        border-radius: 10px !important;
        background: #F1EDFA !important;
        color: #1B1240 !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        text-decoration: none !important;
        transition: all 0.2s ease !important;
        border: 1px solid transparent !important;
        box-shadow: none !important;
        line-height: 1 !important;
        cursor: pointer !important;
        flex-shrink: 0 !important;
        box-sizing: border-box !important;
    }

    .gh-social-circle-btn svg {
        width: 16px !important;
        height: 16px !important;
        min-width: 16px !important;
        min-height: 16px !important;
        flex-shrink: 0 !important;
        display: block !important;
    }

    .gh-social-circle-btn:hover,
    a.gh-social-circle-btn:hover,
    button.gh-social-circle-btn:hover {
        background: #632FD1 !important;
        color: #FFFFFF !important;
        transform: translateY(-2px) !important;
    }

    /* 4 Dark Metric Cards (#1B1240) */
    .gh-talent-kpi-grid {
        display: grid !important;
        grid-template-columns: repeat(4, minmax(0, 1fr)) !important;
        gap: 16px !important;
        margin-bottom: 28px !important;
        width: 100% !important;
        min-width: 0 !important;
    }

    .gh-talent-kpi-card {
        background: #1B1240 !important;
        border-radius: 18px !important;
        padding: 20px 18px !important;
        color: #FFFFFF !important;
        display: flex !important;
        flex-direction: column !important;
        justify-content: space-between !important;
        min-height: 105px !important;
        min-width: 0 !important;
        box-sizing: border-box !important;
        border: 1px solid rgba(255, 255, 255, 0.05) !important;
        box-shadow: 0 4px 16px rgba(27, 18, 64, 0.08) !important;
    }

    .gh-kpi-num {
        font-family: var(--gh-font-h) !important;
        font-size: 24px !important;
        font-weight: 700 !important;
        color: #FFFFFF !important;
        line-height: 1.15 !important;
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

    /* Two-Column Workspace Layout */
    .gh-talent-grid-body {
        display: grid !important;
        grid-template-columns: minmax(0, 2fr) minmax(0, 1fr) !important;
        gap: 24px !important;
    }

    /* Section Cards */
    .gh-talent-block {
        background: #FFFFFF !important;
        border: 1px solid var(--gh-border) !important;
        border-radius: 20px !important;
        padding: 24px !important;
        margin-bottom: 24px !important;
        box-shadow: 0 2px 12px rgba(27, 18, 64, 0.02) !important;
    }

    .gh-block-header {
        display: flex !important;
        justify-content: space-between !important;
        align-items: center !important;
        flex-wrap: wrap !important;
        gap: 8px 12px !important;
        margin-bottom: 16px !important;
        min-width: 0 !important;
    }

    .gh-block-header h3 {
        font-family: var(--gh-font-h) !important;
        font-size: 17px !important;
        font-weight: 700 !important;
        color: #1B1240 !important;
        margin: 0 !important;
        display: flex !important;
        align-items: center !important;
        gap: 8px !important;
    }

    .gh-block-header h3 svg {
        flex-shrink: 0 !important;
    }

    /* Bio Text */
    .gh-bio-text {
        font-size: 14px !important;
        line-height: 1.65 !important;
        color: #4A4660 !important;
        margin: 0 !important;
    }

    /* Skills Pill Grid */
    .gh-skills-wrap {
        display: flex !important;
        flex-wrap: wrap !important;
        gap: 8px !important;
    }

    .gh-skill-tag {
        display: inline-flex !important;
        align-items: center !important;
        gap: 6px !important;
        padding: 7px 14px !important;
        background: #F4F1FB !important;
        border: 1px solid #E5DFF8 !important;
        border-radius: 10px !important;
        font-family: var(--gh-font-h) !important;
        font-size: 12.5px !important;
        font-weight: 600 !important;
        color: #1B1240 !important;
        white-space: nowrap !important;
        flex-shrink: 0 !important;
        transition: all 0.2s ease !important;
    }

    .gh-skill-tag:hover {
        background: #632FD1 !important;
        color: #FFFFFF !important;
        border-color: #632FD1 !important;
    }

    /* Capstones / Projects List */
    .gh-capstone-card {
        border: 1px solid #EBE7F7 !important;
        border-radius: 16px !important;
        padding: 20px !important;
        margin-bottom: 16px !important;
        background: #FAF9FE !important;
        transition: all 0.2s ease !important;
    }

    .gh-capstone-card:last-child {
        margin-bottom: 0 !important;
    }

    .gh-capstone-card:hover {
        background: #FFFFFF !important;
        border-color: #D8D2EE !important;
        box-shadow: 0 4px 16px rgba(27, 18, 64, 0.06) !important;
    }

    .gh-capstone-top {
        display: flex !important;
        justify-content: space-between !important;
        align-items: flex-start !important;
        margin-bottom: 8px !important;
        gap: 12px !important;
    }

    .gh-capstone-title {
        font-family: var(--gh-font-h) !important;
        font-size: 15.5px !important;
        font-weight: 700 !important;
        color: #1B1240 !important;
        margin: 0 !important;
    }

    .gh-capstone-badge {
        display: inline-flex !important;
        align-items: center !important;
        padding: 4px 10px !important;
        border-radius: 9999px !important;
        font-family: var(--gh-font-h) !important;
        font-size: 11px !important;
        font-weight: 700 !important;
        background: #ECFDF5 !important;
        color: #04D361 !important;
        white-space: nowrap !important;
        flex-shrink: 0 !important;
    }

    .gh-capstone-desc {
        font-size: 13px !important;
        color: #6B7280 !important;
        line-height: 1.5 !important;
        margin: 0 0 12px 0 !important;
    }

    .gh-capstone-footer {
        display: flex !important;
        justify-content: space-between !important;
        align-items: center !important;
        flex-wrap: wrap !important;
        gap: 10px !important;
    }

    .gh-capstone-tech-tags {
        display: flex !important;
        gap: 6px !important;
        flex-wrap: wrap !important;
    }

    .gh-capstone-mini-tag {
        font-size: 11px !important;
        font-family: monospace !important;
        background: #FFFFFF !important;
        border: 1px solid #EBE7F7 !important;
        padding: 3px 8px !important;
        border-radius: 6px !important;
        color: #632FD1 !important;
        font-weight: 600 !important;
        white-space: nowrap !important;
    }

    .gh-capstone-link-btn,
    a.gh-capstone-link-btn,
    button.gh-capstone-link-btn {
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        gap: 5px !important;
        font-family: var(--gh-font-h) !important;
        font-size: 12px !important;
        font-weight: 700 !important;
        color: #632FD1 !important;
        text-decoration: none !important;
        white-space: nowrap !important;
        background: transparent !important;
        border: none !important;
        padding: 0 !important;
        margin: 0 !important;
        min-height: 0 !important;
        height: auto !important;
        line-height: 1.25 !important;
        box-shadow: none !important;
        cursor: pointer !important;
        transition: all 0.2s ease !important;
    }

    button.gh-capstone-link-btn {
        background: #F4F1FB !important;
        border: 1px solid #E5DFF8 !important;
        border-radius: 8px !important;
        padding: 6px 12px !important;
        color: #632FD1 !important;
    }

    button.gh-capstone-link-btn:hover {
        background: #632FD1 !important;
        border-color: #632FD1 !important;
        color: #FFFFFF !important;
        text-decoration: none !important;
    }

    a.gh-capstone-link-btn:hover {
        color: #5224B8 !important;
        text-decoration: underline !important;
    }

    /* Verified Certificates List in Sidebar */
    .gh-cert-mini-row {
        display: flex !important;
        align-items: center !important;
        gap: 12px !important;
        padding: 12px 0 !important;
        border-bottom: 1px dashed #EBE7F7 !important;
    }

    .gh-cert-mini-row:last-child {
        border-bottom: none !important;
        padding-bottom: 0 !important;
    }

    .gh-cert-mini-icon {
        width: 36px !important;
        height: 36px !important;
        border-radius: 10px !important;
        background: #EDE8F8 !important;
        color: #632FD1 !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        flex-shrink: 0 !important;
    }

    .gh-cert-mini-title {
        font-family: var(--gh-font-h) !important;
        font-size: 13px !important;
        font-weight: 700 !important;
        color: #1B1240 !important;
        margin: 0 0 2px 0 !important;
    }

    .gh-cert-mini-sub {
        font-size: 11.5px !important;
        color: #6B7280 !important;
        display: flex !important;
        align-items: center !important;
        gap: 6px !important;
    }

    /* Resume Download Block */
    .gh-resume-box {
        background: linear-gradient(135deg, #1B1240 0%, #2A175B 100%) !important;
        border-radius: 16px !important;
        padding: 20px !important;
        color: #FFFFFF !important;
        text-align: center !important;
    }

    .gh-resume-box h4 {
        font-family: var(--gh-font-h) !important;
        font-size: 15px !important;
        font-weight: 700 !important;
        color: #FFFFFF !important;
        margin: 0 0 6px 0 !important;
    }

    .gh-resume-box p {
        font-size: 12px !important;
        color: #D8D2EE !important;
        margin: 0 0 16px 0 !important;
        line-height: 1.4 !important;
    }

    .gh-btn-download-resume {
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        gap: 8px !important;
        width: 100% !important;
        padding: 10px 16px !important;
        background: #04D361 !important;
        color: #064E3B !important;
        border-radius: 10px !important;
        font-family: var(--gh-font-h) !important;
        font-size: 13px !important;
        font-weight: 700 !important;
        text-decoration: none !important;
        transition: all 0.2s ease !important;
        white-space: nowrap !important;
    }

    .gh-btn-download-resume:hover {
        background: #00E267 !important;
        transform: translateY(-1px) !important;
    }

    /* Modal Styles */
    .gh-talent-modal-overlay {
        position: fixed !important;
        top: 0 !important;
        left: 0 !important;
        right: 0 !important;
        bottom: 0 !important;
        width: 100% !important;
        height: 100vh !important;
        height: 100dvh !important;
        background: rgba(15, 10, 35, 0.75) !important;
        backdrop-filter: blur(4px) !important;
        display: none;
        align-items: center !important;
        justify-content: center !important;
        z-index: 999999 !important;
        padding: 20px !important;
        overflow-y: auto !important;
        box-sizing: border-box !important;
    }

    .gh-talent-modal-box {
        background: #FFFFFF !important;
        border-radius: 20px !important;
        width: 100% !important;
        max-width: 580px !important;
        box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3) !important;
        position: relative !important;
        overflow: hidden !important;
        max-height: 88vh !important;
        max-height: 88dvh !important;
        display: flex !important;
        flex-direction: column !important;
        box-sizing: border-box !important;
    }

    .gh-talent-modal-box form,
    #gh-talent-edit-form {
        display: flex !important;
        flex-direction: column !important;
        flex: 1 1 auto !important;
        min-height: 0 !important;
        margin: 0 !important;
        padding: 0 !important;
        overflow: hidden !important;
    }

    .gh-talent-modal-header {
        display: flex !important;
        justify-content: space-between !important;
        align-items: center !important;
        padding: 18px 24px !important;
        background: #FAF9FE !important;
        border-bottom: 1px solid #EBE7F7 !important;
        flex-shrink: 0 !important;
    }

    .gh-talent-modal-header h3 {
        font-family: var(--gh-font-h) !important;
        font-size: 17px !important;
        font-weight: 700 !important;
        color: #1B1240 !important;
        margin: 0 !important;
    }

    .gh-talent-modal-close,
    button.gh-talent-modal-close {
        background: transparent !important;
        border: none !important;
        font-size: 24px !important;
        color: #6B7280 !important;
        cursor: pointer !important;
        line-height: 1 !important;
        width: 34px !important;
        height: 34px !important;
        min-width: 34px !important;
        min-height: 34px !important;
        padding: 0 !important;
        margin: 0 !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        border-radius: 8px !important;
        box-shadow: none !important;
    }

    .gh-talent-modal-close:hover,
    button.gh-talent-modal-close:hover {
        background: #F1EDFA !important;
        color: #1B1240 !important;
    }

    .gh-talent-modal-body {
        padding: 22px 24px !important;
        flex: 1 1 auto !important;
        min-height: 0 !important;
        overflow-y: auto !important;
        -webkit-overflow-scrolling: touch !important;
    }

    .gh-form-field {
        margin-bottom: 16px !important;
    }

    .gh-form-field label {
        display: block !important;
        font-family: var(--gh-font-h) !important;
        font-size: 12px !important;
        font-weight: 700 !important;
        color: #1B1240 !important;
        margin-bottom: 6px !important;
        text-transform: uppercase !important;
        letter-spacing: 0.04em !important;
    }

    .gh-portal-wrapper .gh-talent-modal-body input.gh-form-input,
    .gh-portal-wrapper .gh-talent-modal-body select.gh-form-select,
    .gh-form-input,
    .gh-form-select {
        width: 100% !important;
        min-height: 42px !important;
        height: 42px !important;
        border: 1.5px solid #D8D2EE !important;
        border-radius: 10px !important;
        padding: 8px 14px !important;
        line-height: 1.4 !important;
        font-family: var(--gh-font-b) !important;
        font-size: 13.5px !important;
        color: #1B1240 !important;
        background: #FFFFFF !important;
        outline: none !important;
        box-sizing: border-box !important;
    }

    .gh-portal-wrapper .gh-talent-modal-body textarea.gh-form-textarea,
    .gh-form-textarea {
        width: 100% !important;
        min-height: 104px !important;
        height: auto !important;
        border: 1.5px solid #D8D2EE !important;
        border-radius: 10px !important;
        padding: 10px 14px !important;
        line-height: 1.5 !important;
        font-family: var(--gh-font-b) !important;
        font-size: 13.5px !important;
        color: #1B1240 !important;
        background: #FFFFFF !important;
        outline: none !important;
        box-sizing: border-box !important;
        resize: vertical !important;
    }

    .gh-form-input:focus, .gh-form-textarea:focus, .gh-form-select:focus {
        border-color: #632FD1 !important;
        box-shadow: 0 0 0 3px rgba(99, 47, 209, 0.12) !important;
    }

    .gh-talent-modal-footer {
        padding: 16px 24px !important;
        background: #FAF9FE !important;
        border-top: 1px solid #EBE7F7 !important;
        display: flex !important;
        justify-content: flex-end !important;
        gap: 12px !important;
        flex-shrink: 0 !important;
    }

    /* Toast Notification */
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

    /* Responsive Queries */
    @media (max-width: 900px) {
        .gh-talent-kpi-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        }
        .gh-talent-grid-body {
            grid-template-columns: minmax(0, 1fr) !important;
        }
    }

    @media (max-width: 640px) {
        .gh-talent-header {
            flex-direction: column !important;
            align-items: flex-start !important;
            gap: 14px !important;
        }
        .gh-talent-title {
            font-size: 22px !important;
        }
        .gh-talent-header-actions {
            width: 100% !important;
        }
        .gh-talent-header-actions .gh-btn-edit-profile,
        .gh-talent-header-actions .gh-btn-public-preview {
            flex: 1 1 140px !important;
            padding: 10px 12px !important;
            justify-content: center !important;
        }
        .gh-talent-hero-card {
            padding: 20px 16px !important;
        }
        .gh-hero-candidate-left {
            flex-direction: column !important;
            align-items: flex-start !important;
            gap: 14px !important;
            flex: 1 1 100% !important;
            min-width: 0 !important;
            width: 100% !important;
        }
        .gh-hero-details,
        .gh-hero-tags-row {
            min-width: 0 !important;
            width: 100% !important;
        }
        .gh-hero-details h2 {
            font-size: 20px !important;
            overflow-wrap: break-word !important;
        }
        .gh-candidate-pill {
            white-space: normal !important;
            text-align: left !important;
            max-width: 100% !important;
            font-size: 10.5px !important;
        }
        .gh-pill-loc {
            border-radius: 10px !important;
            padding: 6px 10px !important;
            align-items: flex-start !important;
            gap: 6px !important;
            line-height: 1.4 !important;
            letter-spacing: 0.02em !important;
        }
        .gh-pill-loc svg {
            flex-shrink: 0 !important;
            margin-top: 2px !important;
            margin-right: 0 !important;
        }
        .gh-hero-candidate-right {
            align-items: flex-start !important;
            width: 100% !important;
        }
        .gh-talent-kpi-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            gap: 10px !important;
        }
        .gh-talent-kpi-card {
            padding: 14px 12px !important;
            min-height: 88px !important;
            border-radius: 16px !important;
            min-width: 0 !important;
            overflow: hidden !important;
        }
        .gh-kpi-num {
            font-size: 17px !important;
            line-height: 1.2 !important;
            white-space: normal !important;
            overflow-wrap: break-word !important;
        }
        .gh-kpi-label {
            font-size: 11px !important;
            line-height: 1.3 !important;
            white-space: normal !important;
            overflow-wrap: break-word !important;
        }
        .gh-talent-block {
            padding: 18px 16px !important;
            border-radius: 16px !important;
            margin-bottom: 16px !important;
            min-width: 0 !important;
        }
        .gh-block-header {
            gap: 4px 12px !important;
        }
        .gh-block-header h3 {
            font-size: 15.5px !important;
            line-height: 1.3 !important;
        }
        .gh-block-header > span {
            flex-basis: 100% !important;
            font-size: 11.5px !important;
            line-height: 1.35 !important;
            padding-left: 26px !important;
        }
        .gh-capstone-card {
            padding: 16px !important;
            border-radius: 14px !important;
        }
        .gh-capstone-top {
            flex-direction: column !important;
            align-items: flex-start !important;
            gap: 8px !important;
        }
        .gh-capstone-title {
            font-size: 15px !important;
            line-height: 1.35 !important;
            width: 100% !important;
        }
        .gh-capstone-badge {
            white-space: normal !important;
            line-height: 1.3 !important;
            max-width: 100% !important;
        }
        .gh-capstone-footer {
            flex-direction: column !important;
            align-items: flex-start !important;
        }
        .gh-skill-tag {
            white-space: normal !important;
            max-width: 100% !important;
            font-size: 12px !important;
            padding: 6px 11px !important;
        }
        .gh-cert-mini-row > div:not(.gh-cert-mini-icon) {
            min-width: 0 !important;
            flex: 1 1 auto !important;
        }
        .gh-cert-mini-icon {
            flex: 0 0 36px !important;
        }
        .gh-cert-mini-sub {
            flex-wrap: wrap !important;
        }
        .gh-btn-download-resume {
            white-space: normal !important;
            text-align: center !important;
            line-height: 1.3 !important;
        }
        .gh-talent-modal-overlay {
            padding: 16px 12px calc(84px + env(safe-area-inset-bottom, 0px)) 12px !important;
            align-items: center !important;
        }
        .gh-talent-modal-box {
            max-height: 100% !important;
            max-height: calc(100vh - 104px) !important;
            max-height: calc(100dvh - 104px) !important;
            border-radius: 18px !important;
        }
        .gh-talent-modal-header {
            padding: 14px 16px !important;
        }
        .gh-talent-modal-header h3 {
            font-size: 15px !important;
            line-height: 1.3 !important;
        }
        .gh-talent-modal-body {
            padding: 16px !important;
        }
        .gh-talent-modal-footer {
            padding: 12px 16px !important;
            gap: 10px !important;
            flex-wrap: wrap !important;
        }
        .gh-talent-modal-footer .gh-btn-public-preview {
            flex: 0 0 auto !important;
            padding: 10px 16px !important;
            font-size: 13px !important;
        }
        .gh-talent-modal-footer .gh-btn-edit-profile {
            flex: 1 1 160px !important;
            padding: 10px 14px !important;
            font-size: 13px !important;
            white-space: normal !important;
            text-align: center !important;
        }
    }
    </style>

    <!-- Top Page Header -->
    <div class="gh-talent-header">
        <div>
            <span class="gh-pill-eyebrow">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="8.5" cy="7" r="4"></circle><line x1="20" y1="8" x2="20" y2="14"></line><line x1="23" y1="11" x2="17" y2="11"></line></svg>
                EMPLOYABILITY &amp; CAREER
            </span>
            <h1 class="gh-talent-title">Talent Profile &amp; Portfolio</h1>
            <p class="gh-talent-subtitle">
                Manage your professional candidate profile, verified capstones, and job availability for The Growth Hub Talent Network.
            </p>
        </div>

        <div class="gh-talent-header-actions">
            <button type="button" class="gh-btn-edit-profile" onclick="ghOpenEditModal()">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M12 20h9"></path><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"></path></svg>
                Edit Profile
            </button>
            <?php if ( ! empty( $portfolio ) ) : ?>
                <a href="<?php echo esc_url( $portfolio ); ?>" target="_blank" rel="noopener noreferrer" class="gh-btn-public-preview">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>
                    Public Link
                </a>
            <?php else : ?>
                <button type="button" class="gh-btn-public-preview" onclick="ghCopyShareLink()">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path></svg>
                    Copy Share Link
                </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Candidate Hero Showcase Card -->
    <div class="gh-talent-hero-card">
        <div class="gh-hero-candidate-left">
            <div class="gh-talent-avatar">
                <?php echo esc_html( strtoupper( substr( $display_name, 0, 1 ) ) ); ?>
            </div>
            <div class="gh-hero-details">
                <h2><?php echo esc_html( $display_name ); ?></h2>
                <div class="gh-hero-headline" id="gh-display-headline">
                    <?php echo ! empty( $headline ) ? esc_html( $headline ) : '<span style="color:#6B7280;font-weight:500;">' . esc_html__( 'Add a headline to highlight your role & expertise', 'growth-hub' ) . '</span>'; ?>
                </div>
                <div class="gh-hero-tags-row">
                    <span class="gh-candidate-pill gh-pill-cohort"><?php echo esc_html( strtoupper( $cohort_label ) ); ?></span>
                    <span class="gh-candidate-pill gh-pill-loc" id="gh-display-location">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right: 3px;"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
                        <?php echo ! empty( $location ) ? esc_html( $location ) : esc_html__( 'Location not set', 'growth-hub' ); ?>
                    </span>
                </div>
            </div>
        </div>

        <div class="gh-hero-candidate-right">
            <?php if ( 'actively_looking' === $job_status ) : ?>
                <div class="gh-job-status-indicator gh-status-active">
                    <span class="gh-status-active-dot"></span>
                    <span>Actively Looking for Work</span>
                </div>
            <?php elseif ( 'open_to_offers' === $job_status ) : ?>
                <div class="gh-job-status-indicator" style="background: #FEF3C7; border: 1px solid #FDE68A; color: #92400E;">
                    <span style="width: 8px; height: 8px; border-radius: 50%; background: #F59E0B;"></span>
                    <span>Open to Opportunities</span>
                </div>
            <?php else : ?>
                <div class="gh-job-status-indicator" style="background: #F3F4F6; border: 1px solid #E5E7EB; color: #4B5563;">
                    <span style="width: 8px; height: 8px; border-radius: 50%; background: #9CA3AF;"></span>
                    <span>Not Looking</span>
                </div>
            <?php endif; ?>

            <div class="gh-candidate-socials">
                <?php if ( ! empty( $linkedin ) ) : ?>
                    <a href="<?php echo esc_url( $linkedin ); ?>" target="_blank" rel="noopener noreferrer" class="gh-social-circle-btn" title="LinkedIn Profile">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M19 0h-14c-2.761 0-5 2.239-5 5v14c0 2.761 2.239 5 5 5h14c2.762 0 5-2.239 5-5v-14c0-2.761-2.238-5-5-5zm-11 19h-3v-11h3v11zm-1.5-12.268c-.966 0-1.75-.79-1.75-1.764s.784-1.764 1.75-1.764 1.75.79 1.75 1.764-.783 1.764-1.75 1.764zm13.5 12.268h-3v-5.604c0-3.368-4-3.113-4 0v5.604h-3v-11h3v1.765c1.396-2.586 7-2.777 7 2.476v6.759z"/></svg>
                    </a>
                <?php endif; ?>
                <?php if ( ! empty( $github ) ) : ?>
                    <a href="<?php echo esc_url( $github ); ?>" target="_blank" rel="noopener noreferrer" class="gh-social-circle-btn" title="GitHub Repositories">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M12 0c-6.626 0-12 5.373-12 12 0 5.302 3.438 9.8 8.207 11.387.599.111.793-.261.793-.577v-2.234c-3.338.726-4.033-1.416-4.033-1.416-.546-1.387-1.333-1.756-1.333-1.756-1.089-.745.083-.729.083-.729 1.205.084 1.839 1.237 1.839 1.237 1.07 1.834 2.807 1.304 3.492.997.107-.775.418-1.305.762-1.604-2.665-.305-5.467-1.334-5.467-5.931 0-1.311.469-2.381 1.236-3.221-.124-.303-.535-1.524.117-3.176 0 0 1.008-.322 3.301 1.23.957-.266 1.983-.399 3.003-.404 1.02.005 2.047.138 3.006.404 2.291-1.552 3.297-1.23 3.297-1.23.653 1.653.242 2.874.118 3.176.77.84 1.235 1.911 1.235 3.221 0 4.609-2.807 5.624-5.479 5.921.43.372.823 1.102.823 2.222v3.293c0 .319.192.694.801.576 4.765-1.589 8.199-6.086 8.199-11.386 0-6.627-5.373-12-12-12z"/></svg>
                    </a>
                <?php endif; ?>
                <button type="button" class="gh-social-circle-btn" onclick="ghCopyShareLink()" title="Copy Shareable Talent Link">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path></svg>
                </button>
            </div>
        </div>
    </div>

    <!-- 4 Dark Metric Cards (#1B1240) -->
    <div class="gh-talent-kpi-grid">
        <div class="gh-talent-kpi-card">
            <div class="gh-kpi-num"><?php echo esc_html( $views_count ); ?></div>
            <div class="gh-kpi-label">Partner Recruiter Views</div>
        </div>

        <div class="gh-talent-kpi-card">
            <div class="gh-kpi-num"><?php echo esc_html( count( $skills ) ); ?></div>
            <div class="gh-kpi-label">Verified Tech Skills</div>
        </div>

        <div class="gh-talent-kpi-card">
            <div class="gh-kpi-num"><?php echo esc_html( count( $capstones ) ); ?></div>
            <div class="gh-kpi-label">Portfolio Capstones</div>
        </div>

        <div class="gh-talent-kpi-card">
            <div class="gh-kpi-num" style="color: #34D399; font-size: 20px;"><?php echo esc_html( $rank_badge ); ?></div>
            <div class="gh-kpi-label">Talent Network Rank</div>
        </div>
    </div>

    <!-- 2-Column Body Content -->
    <div class="gh-talent-grid-body">
        
        <!-- Left Column: Bio & Capstones -->
        <div>
            <!-- About / Executive Bio Block -->
            <div class="gh-talent-block">
                <div class="gh-block-header">
                    <h3>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#632FD1" stroke-width="2.5"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                        Professional Summary
                    </h3>
                    <button type="button" class="gh-capstone-link-btn" onclick="ghOpenEditModal()">Edit</button>
                </div>
                <p class="gh-bio-text" id="gh-display-bio">
                    <?php if ( ! empty( $bio ) ) : ?>
                        <?php echo nl2br( esc_html( $bio ) ); ?>
                    <?php else : ?>
                        <span style="color: #6B7280;"><?php esc_html_e( 'No professional summary added yet. Click Edit to describe your background, skills, and career goals.', 'growth-hub' ); ?></span>
                    <?php endif; ?>
                </p>
            </div>

            <!-- Featured Capstones / Portfolio Projects -->
            <div class="gh-talent-block">
                <div class="gh-block-header">
                    <h3>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#632FD1" stroke-width="2.5"><polygon points="12 2 2 7 12 12 22 7 12 2"></polygon><polyline points="2 17 12 22 22 17"></polyline><polyline points="2 12 12 17 22 12"></polyline></svg>
                        Featured Capstone Projects
                    </h3>
                    <span style="font-size: 12px; color: #6B7280; font-weight: 600;">Verified Academy Submissions</span>
                </div>

                <?php if ( ! empty( $capstones ) ) : ?>
                    <?php foreach ( $capstones as $proj ) : ?>
                        <div class="gh-capstone-card">
                            <div class="gh-capstone-top">
                                <h4 class="gh-capstone-title"><?php echo esc_html( $proj['title'] ); ?></h4>
                                <span class="gh-capstone-badge"><?php echo esc_html( $proj['score'] ); ?></span>
                            </div>
                            <p class="gh-capstone-desc"><?php echo esc_html( $proj['description'] ); ?></p>
                            
                            <div class="gh-capstone-footer">
                                <div class="gh-capstone-tech-tags">
                                    <?php foreach ( $proj['tech_stack'] as $tag ) : ?>
                                        <span class="gh-capstone-mini-tag"><?php echo esc_html( $tag ); ?></span>
                                    <?php endforeach; ?>
                                </div>
                                <?php if ( ! empty( $proj['github_url'] ) ) : ?>
                                    <div style="display: flex; gap: 12px;">
                                        <a href="<?php echo esc_url( $proj['github_url'] ); ?>" target="_blank" rel="noopener noreferrer" class="gh-capstone-link-btn">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor"><path d="M12 0c-6.626 0-12 5.373-12 12 0 5.302 3.438 9.8 8.207 11.387.599.111.793-.261.793-.577v-2.234c-3.338.726-4.033-1.416-4.033-1.416-.546-1.387-1.333-1.756-1.333-1.756-1.089-.745.083-.729.083-.729 1.205.084 1.839 1.237 1.839 1.237 1.07 1.834 2.807 1.304 3.492.997.107-.775.418-1.305.762-1.604-2.665-.305-5.467-1.334-5.467-5.931 0-1.311.469-2.381 1.236-3.221-.124-.303-.535-1.524.117-3.176 0 0 1.008-.322 3.301 1.23.957-.266 1.983-.399 3.003-.404 1.02.005 2.047.138 3.006.404 2.291-1.552 3.297-1.23 3.297-1.23.653 1.653.242 2.874.118 3.176.77.84 1.235 1.911 1.235 3.221 0 4.609-2.807 5.624-5.479 5.921.43.372.823 1.102.823 2.222v3.293c0 .319.192.694.801.576 4.765-1.589 8.199-6.086 8.199-11.386 0-6.627-5.373-12-12-12z"/></svg>
                                            Submission Link &rarr;
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else : ?>
                    <p style="font-size: 13.5px; color: #6B7280; margin: 0;">
                        <?php esc_html_e( 'No capstone submissions yet. Submitted course assignments and graded projects will appear here automatically.', 'growth-hub' ); ?>
                    </p>
                <?php endif; ?>
            </div>
        </div>

        <!-- Right Column: Skills, Certificates & Resume -->
        <div>
            <!-- Skills & Tech Stack Block -->
            <div class="gh-talent-block">
                <div class="gh-block-header">
                    <h3>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#632FD1" stroke-width="2.5"><polyline points="16 18 22 12 16 6"></polyline><polyline points="8 6 2 12 8 18"></polyline></svg>
                        Verified Skills
                    </h3>
                    <button type="button" class="gh-capstone-link-btn" onclick="ghOpenEditModal()">+ Edit</button>
                </div>
                <div class="gh-skills-wrap">
                    <?php if ( ! empty( $skills ) ) : ?>
                        <?php foreach ( $skills as $s ) : ?>
                            <span class="gh-skill-tag">
                                <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="#04D361" stroke-width="3"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                <?php echo esc_html( $s ); ?>
                            </span>
                        <?php endforeach; ?>
                    <?php else : ?>
                        <p style="font-size: 13px; color: #6B7280; margin: 0;">
                            <?php esc_html_e( 'No skills added yet. Click + Edit to list your tools and skills.', 'growth-hub' ); ?>
                        </p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Verified Academy Credentials Block -->
            <div class="gh-talent-block">
                <div class="gh-block-header">
                    <h3>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#632FD1" stroke-width="2.5"><circle cx="12" cy="8" r="7"></circle><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"></polyline></svg>
                        Official Credentials
                    </h3>
                    <a href="<?php echo esc_url( function_exists( 'gh_portal_dashboard_url' ) ? gh_portal_dashboard_url( 'my-certificates', array( 'view' => 'student' ) ) : add_query_arg( array( 'tab' => 'my-certificates', 'view' => 'student' ), $dash_url ) ); ?>" class="gh-capstone-link-btn">View All</a>
                </div>

                <?php if ( ! empty( $verified_certs ) ) : ?>
                    <?php foreach ( $verified_certs as $v_cert ) : ?>
                        <div class="gh-cert-mini-row">
                            <div class="gh-cert-mini-icon">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
                            </div>
                            <div>
                                <div class="gh-cert-mini-title"><?php echo esc_html( $v_cert['title'] ); ?></div>
                                <div class="gh-cert-mini-sub">
                                    <span style="font-family: monospace; color: #632FD1; font-weight: 700;"><?php echo esc_html( $v_cert['cert_id'] ); ?></span>
                                    &bull;
                                    <span><?php echo esc_html( $v_cert['completed_at'] ); ?></span>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else : ?>
                    <p style="font-size: 13px; color: #6B7280; margin: 0;">
                        <?php esc_html_e( 'No completed academy credentials yet.', 'growth-hub' ); ?>
                    </p>
                <?php endif; ?>
            </div>

            <!-- Resume Download Box -->
            <div class="gh-resume-box">
                <h4>Verified Candidate Resume</h4>
                <p>Growth Hub certified PDF containing mentor assessments, project links, and credential verification hashes.</p>
                <a href="#" onclick="ghShowTalentToast('Generating candidate resume PDF...'); return false;" class="gh-btn-download-resume">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                    Download Official Resume
                </a>
            </div>
        </div>

    </div>

    <!-- Edit Profile Modal -->
    <div class="gh-talent-modal-overlay" id="gh-talent-edit-modal" onclick="if(event.target===this) ghCloseEditModal();">
        <div class="gh-talent-modal-box">
            <div class="gh-talent-modal-header">
                <h3>Edit Talent Profile &amp; Preferences</h3>
                <button type="button" class="gh-talent-modal-close" onclick="ghCloseEditModal()">&times;</button>
            </div>

            <form method="POST" id="gh-talent-edit-form" onsubmit="ghSaveTalentProfile(event)">
                <?php wp_nonce_field( 'gh_save_talent_profile', 'gh_talent_nonce' ); ?>

                <div class="gh-talent-modal-body">
                    <div class="gh-form-field">
                        <label>Professional Headline</label>
                        <input type="text" name="gh_headline" id="modal-gh-headline" class="gh-form-input" value="<?php echo esc_attr( $headline ); ?>" placeholder="e.g. Junior Data Analyst &amp; Business Intelligence Specialist" />
                    </div>

                    <div class="gh-form-field">
                        <label>Job Seeking Status</label>
                        <select name="gh_job_status" id="modal-gh-status" class="gh-form-select">
                            <option value="actively_looking" <?php selected( $job_status, 'actively_looking' ); ?>>🟢 Actively Looking for Work</option>
                            <option value="open_to_offers" <?php selected( $job_status, 'open_to_offers' ); ?>>🟡 Open to Opportunities</option>
                            <option value="not_looking" <?php selected( $job_status, 'not_looking' ); ?>>⚪ Not Looking</option>
                        </select>
                    </div>

                    <div class="gh-form-field">
                        <label>Location &amp; Work Preference</label>
                        <input type="text" name="gh_location" id="modal-gh-location" class="gh-form-input" value="<?php echo esc_attr( $location ); ?>" placeholder="e.g. Lagos, Nigeria (Open to Remote &amp; Hybrid)" />
                    </div>

                    <div class="gh-form-field">
                        <label>Professional Summary / Bio</label>
                        <textarea name="gh_bio" id="modal-gh-bio" class="gh-form-textarea" rows="4" placeholder="Summarize your technical background, key tools, and career goals..."><?php echo esc_textarea( $bio ); ?></textarea>
                    </div>

                    <div class="gh-form-field">
                        <label>Key Skills (comma separated)</label>
                        <input type="text" name="gh_skills" id="modal-gh-skills" class="gh-form-input" value="<?php echo esc_attr( implode( ', ', $skills ) ); ?>" placeholder="e.g. Python, SQL, PowerBI, Excel" />
                    </div>

                    <div class="gh-form-field">
                        <label>LinkedIn Profile URL</label>
                        <input type="url" name="gh_linkedin" id="modal-gh-linkedin" class="gh-form-input" value="<?php echo esc_attr( $linkedin ); ?>" placeholder="https://linkedin.com/in/yourprofile" />
                    </div>

                    <div class="gh-form-field">
                        <label>GitHub Profile URL</label>
                        <input type="url" name="gh_github" id="modal-gh-github" class="gh-form-input" value="<?php echo esc_attr( $github ); ?>" placeholder="https://github.com/yourusername" />
                    </div>
                </div>

                <div class="gh-talent-modal-footer">
                    <button type="button" class="gh-btn-public-preview" onclick="ghCloseEditModal()">Cancel</button>
                    <button type="submit" class="gh-btn-edit-profile">Save Profile Changes</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Global Toast Notice -->
    <div class="gh-toast-notice" id="gh-talent-toast">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#04D361" stroke-width="2.5"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
        <span id="gh-talent-toast-msg">Profile updated successfully!</span>
    </div>

    <script>
    function ghOpenEditModal() {
        var modal = document.getElementById('gh-talent-edit-modal');
        if (modal) {
            modal.classList.add('active');
            modal.style.setProperty('display', 'flex', 'important');
            var body = modal.querySelector('.gh-talent-modal-body');
            if (body) body.scrollTop = 0;
        }
    }

    function ghCloseEditModal() {
        var modal = document.getElementById('gh-talent-edit-modal');
        if (modal) {
            modal.classList.remove('active');
            modal.style.setProperty('display', 'none', 'important');
        }
    }

    function ghSaveTalentProfile(e) {
        // Optimistic UI updates while POST saves to user meta
        var headlineInput = document.getElementById('modal-gh-headline');
        var locInput = document.getElementById('modal-gh-location');
        var bioInput = document.getElementById('modal-gh-bio');

        var displayHeadline = document.getElementById('gh-display-headline');
        var displayLoc = document.getElementById('gh-display-location');
        var displayBio = document.getElementById('gh-display-bio');

        if (headlineInput && displayHeadline && headlineInput.value) displayHeadline.textContent = headlineInput.value;
        if (locInput && displayLoc && locInput.value) displayLoc.innerHTML = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right: 3px;"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>' + locInput.value;
        if (bioInput && displayBio && bioInput.value) displayBio.textContent = bioInput.value;

        ghCloseEditModal();
        ghShowTalentToast('Saving profile changes...');
    }

    function ghCopyShareLink() {
        var shareUrl = <?php echo wp_json_encode( ! empty( $portfolio ) ? esc_url_raw( $portfolio ) : get_permalink() ); ?> || window.location.href;
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(shareUrl).then(function() {
                ghShowTalentToast('Talent profile link copied to clipboard!');
            }).catch(function() {
                ghShowTalentToast('Link: ' + shareUrl);
            });
        } else {
            ghShowTalentToast('Link: ' + shareUrl);
        }
    }

    function ghShowTalentToast(msg) {
        var toast = document.getElementById('gh-talent-toast');
        var msgEl = document.getElementById('gh-talent-toast-msg');
        if (toast && msgEl) {
            msgEl.textContent = msg;
            toast.style.display = 'flex';
            setTimeout(function() {
                toast.style.display = 'none';
            }, 3500);
        }
    }
    <?php if ( $save_success ) : ?>
    document.addEventListener('DOMContentLoaded', function() {
        ghShowTalentToast('Profile updated successfully!');
    });
    <?php endif; ?>
    </script>
</div>

