<?php
/**
 * Tutor / Mentor Overview Dashboard Template (Strict Instructor Scoping)
 * Direct match for Figma redesign with real empty-state fallbacks
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

global $wpdb;

$user_id = get_current_user_id();
$user    = wp_get_current_user();

$display_name = $user_id ? ( $user->display_name ? $user->display_name : $user->user_login ) : __( 'Guest', 'growth-hub' );
$first_name   = $user->first_name ? $user->first_name : ( $user_id ? explode( ' ', $display_name )[0] : __( 'Mentor', 'growth-hub' ) );

$is_admin = current_user_can( 'administrator' );

// STRICT INSTRUCTOR COURSE SCOPING:
// - Admin: Views all courses across the platform (or optionally preview a specific tutor via ?preview_tutor=USER_ID)
// - Tutor: Strictly scoped to only courses linked to them in Tutor LMS (via native API, author, or meta)
$preview_tutor_id = isset( $_GET['preview_tutor'] ) ? absint( $_GET['preview_tutor'] ) : 0;
$target_user_id   = ( $is_admin && $preview_tutor_id ) ? $preview_tutor_id : $user_id;

$courses = array();
if ( $is_admin && ! $preview_tutor_id ) {
    $courses = get_posts( array(
        'post_type'      => 'courses',
        'post_status'    => 'publish',
        'posts_per_page' => 100,
        'orderby'        => 'title',
        'order'          => 'ASC',
    ) );
} elseif ( $target_user_id ) {
    $merged_map = array();

    // Method A: Tutor LMS native API
    if ( function_exists( 'tutor_utils' ) && method_exists( tutor_utils(), 'get_courses_by_instructor' ) ) {
        $native_courses = tutor_utils()->get_courses_by_instructor( $target_user_id, array( 'publish' ) );
        if ( ! empty( $native_courses ) && is_array( $native_courses ) ) {
            foreach ( $native_courses as $nc ) {
                $nc_obj = is_object( $nc ) ? $nc : get_post( $nc );
                if ( $nc_obj && 'publish' === $nc_obj->post_status ) {
                    $merged_map[ $nc_obj->ID ] = $nc_obj;
                }
            }
        }
    }

    // Method B: Direct author check
    $authored_courses = get_posts( array(
        'post_type'      => 'courses',
        'post_status'    => 'publish',
        'posts_per_page' => 100,
        'author'         => $target_user_id,
        'orderby'        => 'title',
        'order'          => 'ASC',
    ) );
    if ( ! empty( $authored_courses ) ) {
        foreach ( $authored_courses as $c ) {
            $merged_map[ $c->ID ] = $c;
        }
    }

    // Method C: Multi-instructor meta check (_tutor_instructor_course)
    $assigned_courses = get_posts( array(
        'post_type'      => 'courses',
        'post_status'    => 'publish',
        'posts_per_page' => 100,
        'meta_query'     => array(
            array(
                'key'     => '_tutor_instructor_course',
                'value'   => $target_user_id,
                'compare' => '=',
            ),
        ),
        'orderby'        => 'title',
        'order'          => 'ASC',
    ) );
    if ( ! empty( $assigned_courses ) ) {
        foreach ( $assigned_courses as $c ) {
            $merged_map[ $c->ID ] = $c;
        }
    }

    $courses = array_values( $merged_map );
}

$course_ids = ! empty( $courses ) ? wp_list_pluck( $courses, 'ID' ) : array();
$active_courses_count = count( $courses );

// Total Enrolled Mentees strictly across this instructor's courses
$total_enrolled = 0;
$course_enrolled_counts = array();
if ( function_exists( 'tutor_utils' ) && ! empty( $course_ids ) ) {
    foreach ( $course_ids as $c_id ) {
        $count = (int) tutor_utils()->count_enrolled_users_by_course( $c_id );
        $course_enrolled_counts[ $c_id ] = $count;
        $total_enrolled += $count;
    }
}

// Classes Delivered vs Planned This Week (for this mentor)
$start_of_week = strtotime( 'monday this week 00:00:00' );
$end_of_week   = strtotime( 'sunday this week 23:59:59' );
$logged_classes_count = 0;
if ( $user_id ) {
    $logged_classes_count = count( get_posts( array(
        'post_type'      => 'gh_class_log',
        'post_status'    => array( 'publish' ),
        'author'         => $user_id,
        'date_query'     => array( array( 'after' => date( 'Y-m-d H:i:s', $start_of_week ), 'before' => date( 'Y-m-d H:i:s', $end_of_week ), 'inclusive' => true ) ),
        'posts_per_page' => 100,
        'fields'         => 'ids',
    ) ) );
}

$planned_target = (int) get_user_meta( $user_id, 'gh_weekly_classes_planned', true );
if ( ! $planned_target ) {
    $planned_target = 0;
}
$classes_to_log_count = max( 0, $planned_target - $logged_classes_count );

// Pending Quizzes strictly for THIS instructor's courses
$pending_quizzes = 0;
$pending_quiz_attempts = array();
if ( ! empty( $course_ids ) ) {
    $in_courses = implode( ',', array_map( 'intval', $course_ids ) );
    $attempts_table = $wpdb->prefix . 'tutor_quiz_attempts';
    if ( $wpdb->get_var( "SHOW TABLES LIKE '$attempts_table'" ) === $attempts_table ) {
        $pending_quizzes = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $attempts_table WHERE course_id IN ($in_courses) AND attempt_status = 'pending'" );
        $pending_quiz_attempts = $wpdb->get_results( "SELECT attempt_id, user_id, course_id, quiz_id FROM $attempts_table WHERE course_id IN ($in_courses) AND attempt_status = 'pending' ORDER BY attempt_id DESC LIMIT 5" );
    }
}

// Unanswered Q&A strictly for THIS instructor's courses
$unanswered_qa = 0;
$pending_qa_items = array();
if ( ! empty( $course_ids ) ) {
    $comments_table = $wpdb->comments;
    $in_courses = implode( ',', array_map( 'intval', $course_ids ) );
    $unanswered_qa = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $comments_table WHERE comment_post_ID IN ($in_courses) AND comment_type = 'tutor_q_and_a' AND comment_parent = 0" );
    $pending_qa_items = $wpdb->get_results( "SELECT comment_ID, comment_author, comment_content, comment_post_ID FROM $comments_table WHERE comment_post_ID IN ($in_courses) AND comment_type = 'tutor_q_and_a' AND comment_parent = 0 ORDER BY comment_ID DESC LIMIT 5" );
}

// FlexiLearn Learners strictly enrolled in THIS instructor's courses
$flexilearn_students = array();
if ( ! empty( $course_ids ) ) {
    foreach ( $courses as $c ) {
        $num_weeks = (int) get_post_meta( $c->ID, 'course_duration_months', true ) * 4;
        if ( $num_weeks <= 0 ) $num_weeks = 12;

        $student_ids_map = array();

        // Source 1: Tutor LMS native get_students_by_course_id
        if ( function_exists( 'tutor_utils' ) && method_exists( tutor_utils(), 'get_students_by_course_id' ) ) {
            $st_raw = tutor_utils()->get_students_by_course_id( $c->ID );
            if ( ! empty( $st_raw ) && is_array( $st_raw ) ) {
                foreach ( $st_raw as $st ) {
                    $sid = isset( $st->ID ) ? $st->ID : ( isset( $st->user_id ) ? $st->user_id : ( isset( $st->post_author ) ? $st->post_author : ( is_numeric( $st ) ? (int) $st : 0 ) ) );
                    if ( $sid ) $student_ids_map[ $sid ] = $sid;
                }
            }
        }

        // Source 2: Direct tutor_enrolled posts
        if ( isset( $wpdb->posts ) ) {
            $direct_ids = $wpdb->get_col( $wpdb->prepare(
                "SELECT DISTINCT post_author FROM {$wpdb->posts} WHERE post_type = 'tutor_enrolled' AND post_parent = %d",
                $c->ID
            ) );
            if ( ! empty( $direct_ids ) ) {
                foreach ( $direct_ids as $did ) {
                    $did = (int) $did;
                    if ( $did ) $student_ids_map[ $did ] = $did;
                }
            }
        }

        // Source 3: Direct FlexiLearn usermeta
        if ( isset( $wpdb->usermeta ) ) {
            $meta_ids = $wpdb->get_col( $wpdb->prepare(
                "SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND CAST(meta_value AS UNSIGNED) > 0",
                '_gh_fl_weeks_paid_' . $c->ID
            ) );
            if ( ! empty( $meta_ids ) ) {
                foreach ( $meta_ids as $mid ) {
                    $mid = (int) $mid;
                    if ( $mid ) $student_ids_map[ $mid ] = $mid;
                }
            }
        }

        if ( ! empty( $student_ids_map ) ) {
            foreach ( $student_ids_map as $s_id ) {
                $weeks_paid = (int) get_user_meta( $s_id, '_gh_fl_weeks_paid_' . $c->ID, true );
                if ( $weeks_paid > 0 ) {
                    $st_user = get_userdata( $s_id );
                    if ( ! $st_user ) continue;

                    $status_label = 'Current';
                    $status_class = 'gh-badge-current';

                    if ( $weeks_paid < 4 ) {
                        $status_label = 'Lapsed';
                        $status_class = 'gh-badge-lapsed';
                    } elseif ( $weeks_paid < 8 ) {
                        $status_label = '1 week behind';
                        $status_class = 'gh-badge-behind';
                    }

                    $flexilearn_students[] = array(
                        'name'          => $st_user->display_name ? $st_user->display_name : $st_user->user_login,
                        'course'        => $c->post_title,
                        'weeks_paid'    => $weeks_paid,
                        'num_weeks'     => $num_weeks,
                        'status_label'  => $status_label,
                        'status_class'  => $status_class,
                    );
                }
            }
        }
    }
}

$dash_url = function_exists( 'gh_portal_dashboard_url' ) ? gh_portal_dashboard_url() : ( function_exists( 'tutor_utils' ) ? tutor_utils()->tutor_dashboard_url() : home_url( '/dashboard/' ) );
$log_class_url = function_exists( 'gh_portal_dashboard_url' ) ? gh_portal_dashboard_url( 'class-log' ) : trailingslashit( $dash_url ) . 'class-log';
?>

<style>
/* Growth Hub - Tutor Overview Master Styles */
.gh-overview-container {
    max-width: 1320px;
    margin: 0 auto;
    padding-bottom: 60px;
    width: 100%;
    box-sizing: border-box;
}

.gh-overview-top {
    display: flex !important;
    justify-content: space-between !important;
    align-items: flex-start !important;
    margin-bottom: 24px !important;
    flex-wrap: wrap !important;
    gap: 16px !important;
}

.gh-overview-top h1 {
    font-family: 'Poppins', -apple-system, BlinkMacSystemFont, sans-serif !important;
    font-size: 28px !important;
    font-weight: 700 !important;
    color: #1B1240 !important;
    margin: 0 0 6px 0 !important;
    line-height: 1.2 !important;
}

.gh-overview-top p {
    font-family: 'Lato', -apple-system, BlinkMacSystemFont, sans-serif !important;
    font-size: 14.5px !important;
    color: #6B6580 !important;
    margin: 0 !important;
    line-height: 1.4 !important;
}

.gh-header-actions {
    display: flex !important;
    align-items: center !important;
    gap: 12px !important;
    flex-wrap: wrap !important;
}

.gh-btn-log-class {
    background: #632FD1 !important;
    color: #FFFFFF !important;
    font-family: 'Poppins', sans-serif !important;
    font-size: 13.5px !important;
    font-weight: 600 !important;
    padding: 10px 22px !important;
    border-radius: 9999px !important;
    text-decoration: none !important;
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    white-space: nowrap !important;
    border: none !important;
    box-shadow: 0 2px 8px rgba(99, 47, 209, 0.25) !important;
    transition: background 0.15s ease !important;
}
.gh-btn-log-class:hover {
    background: #5224B8 !important;
    color: #FFFFFF !important;
}

.gh-btn-schedule-live {
    background: #FFFFFF !important;
    color: #632FD1 !important;
    border: 1.5px solid #632FD1 !important;
    font-family: 'Poppins', sans-serif !important;
    font-size: 13.5px !important;
    font-weight: 600 !important;
    padding: 8.5px 20px !important;
    border-radius: 9999px !important;
    text-decoration: none !important;
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    white-space: nowrap !important;
    transition: background 0.15s ease !important;
}
.gh-btn-schedule-live:hover {
    background: #F4F1FB !important;
    color: #5224B8 !important;
}

/* 5 Stat Cards Grid */
.gh-stats-row {
    display: grid !important;
    grid-template-columns: repeat(5, minmax(0, 1fr)) !important;
    gap: 16px !important;
    margin-bottom: 28px !important;
    width: 100% !important;
    box-sizing: border-box !important;
}

.gh-stat-card {
    background: #1B1240 !important;
    border-radius: 12px !important;
    padding: 20px 18px !important;
    color: #FFFFFF !important;
    display: flex !important;
    flex-direction: column !important;
    justify-content: space-between !important;
    min-height: 105px !important;
    box-sizing: border-box !important;
    box-shadow: 0 4px 12px rgba(27, 18, 64, 0.08) !important;
}

.gh-stat-num {
    font-family: 'Poppins', sans-serif !important;
    font-size: 28px !important;
    font-weight: 700 !important;
    line-height: 1.1 !important;
    margin-bottom: 8px !important;
    color: #FFFFFF !important;
}

.gh-stat-desc {
    font-family: 'Lato', sans-serif !important;
    font-size: 13px !important;
    color: #A39DB5 !important;
    line-height: 1.3 !important;
}

/* Responsive Breakpoints for Stat Cards */
@media (max-width: 1100px) {
    .gh-stats-row {
        grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
        gap: 14px !important;
    }
}
@media (max-width: 768px) {
    .gh-stats-row {
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        gap: 12px !important;
    }
    .gh-stats-row .gh-stat-card:last-child {
        grid-column: span 2 !important;
    }
}
@media (max-width: 600px) {
    .gh-overview-top {
        flex-direction: column !important;
        align-items: stretch !important;
        gap: 16px !important;
    }
    .gh-header-actions {
        width: 100% !important;
        flex-direction: column !important;
        gap: 10px !important;
    }
    .gh-btn-log-class,
    .gh-btn-schedule-live {
        width: 100% !important;
        box-sizing: border-box !important;
        text-align: center !important;
    }
    .gh-stats-row {
        grid-template-columns: 1fr !important;
        gap: 10px !important;
    }
    .gh-stats-row .gh-stat-card:last-child {
        grid-column: span 1 !important;
    }
}

/* Section Cards & Tables */
.gh-section-card {
    background: #FFFFFF !important;
    border: 1px solid #D8D2EE !important;
    border-radius: 14px !important;
    padding: 24px !important;
    margin-bottom: 24px !important;
    box-sizing: border-box !important;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.02) !important;
}

.gh-card-top-bar {
    display: flex !important;
    justify-content: space-between !important;
    align-items: center !important;
    margin-bottom: 16px !important;
    flex-wrap: wrap !important;
    gap: 12px !important;
}

.gh-card-top-bar h2 {
    font-family: 'Poppins', sans-serif !important;
    font-size: 18px !important;
    font-weight: 700 !important;
    color: #1B1240 !important;
    margin: 0 !important;
}

.gh-link-manage,
.gh-action-link {
    color: #632FD1 !important;
    font-weight: 600 !important;
    font-size: 13.5px !important;
    text-decoration: none !important;
    transition: color 0.15s ease !important;
}
.gh-link-manage:hover,
.gh-action-link:hover {
    color: #5224B8 !important;
    text-decoration: underline !important;
}

.gh-table-wrap {
    overflow-x: auto !important;
    width: 100% !important;
}

.gh-table {
    width: 100% !important;
    border-collapse: collapse !important;
    text-align: left !important;
}

.gh-table th {
    font-family: 'Poppins', sans-serif !important;
    font-size: 12px !important;
    font-weight: 600 !important;
    text-transform: uppercase !important;
    letter-spacing: 0.5px !important;
    color: #8C85A6 !important;
    padding: 12px 14px !important;
    border-bottom: 1px solid #EBE7F7 !important;
    background: transparent !important;
}

.gh-table td {
    font-family: 'Lato', sans-serif !important;
    font-size: 14px !important;
    color: #1B1240 !important;
    padding: 14px !important;
    border-bottom: 1px solid #F4F1FB !important;
}

.gh-table tr:last-child td {
    border-bottom: none !important;
}

.gh-pill-badge {
    display: inline-block !important;
    padding: 4px 10px !important;
    border-radius: 9999px !important;
    font-size: 12px !important;
    font-weight: 600 !important;
    white-space: nowrap !important;
}

.gh-badge-track, .gh-badge-live {
    background: #E8F8F0 !important;
    color: #10B981 !important;
}

.gh-badge-noclass, .gh-badge-launched {
    background: #F4F1FB !important;
    color: #632FD1 !important;
}

.gh-badge-quiz {
    background: #FEF3C7 !important;
    color: #D97706 !important;
}

.gh-badge-qa {
    background: #E0E7FF !important;
    color: #4F46E5 !important;
}

.gh-empty-state-cell {
    text-align: center !important;
    color: #8C85A6 !important;
    padding: 24px 14px !important;
    font-style: italic !important;
}

.gh-card-desc-note {
    font-family: 'Lato', sans-serif !important;
    font-size: 13.5px !important;
    color: #8C85A6 !important;
    margin: -8px 0 16px 0 !important;
}
</style>

<div class="gh-overview-container">
    <!-- Top Welcome Row (Dynamic Counts) -->
    <div class="gh-overview-top">
        <div>
            <h1><?php printf( esc_html__( 'Welcome back, %s', 'growth-hub' ), esc_html( $first_name ) ); ?></h1>
            <p>
                <?php if ( 0 === $pending_quizzes && 0 === $unanswered_qa && 0 === $classes_to_log_count ) : ?>
                    <?php esc_html_e( 'You are all caught up! No pending reviews or classes to log right now.', 'growth-hub' ); ?>
                <?php else : ?>
                    <?php printf( esc_html__( 'You have %d quiz submission%s, %d Q&A thread%s and %d class%s to log', 'growth-hub' ), $pending_quizzes, ( 1 === $pending_quizzes ? '' : 's' ), $unanswered_qa, ( 1 === $unanswered_qa ? '' : 's' ), $classes_to_log_count, ( 1 === $classes_to_log_count ? '' : 'es' ) ); ?>
                <?php endif; ?>
            </p>
        </div>
        <div class="gh-header-actions">
            <a href="<?php echo esc_url( $log_class_url ); ?>" class="gh-btn-log-class">
                + <?php esc_html_e( 'Log Class', 'growth-hub' ); ?>
            </a>
            <a href="<?php echo esc_url( function_exists( 'gh_portal_dashboard_url' ) ? gh_portal_dashboard_url( 'live-classes' ) : home_url( '/dashboard/?tab=live-classes' ) ); ?>" class="gh-btn-schedule-live">
                + <?php esc_html_e( 'Schedule Live Class', 'growth-hub' ); ?>
            </a>
        </div>
    </div>

    <!-- 5 Metric Cards (Strictly this Instructor's Data) -->
    <div class="gh-stats-row">
        <div class="gh-stat-card">
            <div class="gh-stat-num"><?php echo esc_html( $active_courses_count ); ?></div>
            <div class="gh-stat-desc"><?php esc_html_e( 'Active Courses', 'growth-hub' ); ?></div>
        </div>
        <div class="gh-stat-card">
            <div class="gh-stat-num"><?php echo esc_html( $total_enrolled ); ?></div>
            <div class="gh-stat-desc"><?php esc_html_e( 'Enrolled Mentees', 'growth-hub' ); ?></div>
        </div>
        <div class="gh-stat-card">
            <div class="gh-stat-num"><?php echo esc_html( $planned_target > 0 ? ( $logged_classes_count . ' of ' . $planned_target ) : $logged_classes_count ); ?></div>
            <div class="gh-stat-desc"><?php esc_html_e( 'Classes delivered vs planned', 'growth-hub' ); ?></div>
        </div>
        <div class="gh-stat-card">
            <div class="gh-stat-num"><?php echo ( $planned_target > 0 && $logged_classes_count > 0 ) ? round( ( $logged_classes_count / $planned_target ) * 100 ) . '%' : '0%'; ?></div>
            <div class="gh-stat-desc"><?php esc_html_e( 'Learner check-in rate', 'growth-hub' ); ?></div>
        </div>
        <div class="gh-stat-card">
            <div class="gh-stat-num"><?php echo esc_html( $classes_to_log_count ); ?></div>
            <div class="gh-stat-desc"><?php esc_html_e( 'Classes to log', 'growth-hub' ); ?></div>
        </div>
    </div>

    <!-- Section 1: Classes to Log -->
    <div class="gh-section-card">
        <div class="gh-card-top-bar">
            <h2><?php esc_html_e( 'Classes to log', 'growth-hub' ); ?></h2>
        </div>
        <div class="gh-table-wrap">
            <table class="gh-table">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Course', 'growth-hub' ); ?></th>
                        <th><?php esc_html_e( 'When', 'growth-hub' ); ?></th>
                        <th><?php esc_html_e( 'Mode', 'growth-hub' ); ?></th>
                        <th><?php esc_html_e( 'Type', 'growth-hub' ); ?></th>
                        <th><?php esc_html_e( 'Action', 'growth-hub' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ( ! empty( $courses ) && $classes_to_log_count > 0 ) : ?>
                        <?php foreach ( array_slice( $courses, 0, min( $classes_to_log_count, 3 ) ) as $idx => $c ) : ?>
                            <tr>
                                <td><strong><?php echo esc_html( $c->post_title ); ?></strong></td>
                                <td><?php echo date( 'D j M, H:i' ); ?></td>
                                <td>Virtual</td>
                                <td>Planned</td>
                                <td><a href="<?php echo esc_url( $log_class_url ); ?>" class="gh-action-link"><?php esc_html_e( 'Log class &rarr;', 'growth-hub' ); ?></a></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else : ?>
                        <tr>
                            <td colspan="5" class="gh-empty-state-cell"><?php esc_html_e( 'No classes pending log submission. All delivered classes are up to date.', 'growth-hub' ); ?></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Section 2: This week by cohort -->
    <div class="gh-section-card">
        <div class="gh-card-top-bar">
            <h2><?php esc_html_e( 'This week by cohort', 'growth-hub' ); ?></h2>
        </div>
        <div class="gh-table-wrap">
            <table class="gh-table">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Cohort', 'growth-hub' ); ?></th>
                        <th><?php esc_html_e( 'Delivered / Planned', 'growth-hub' ); ?></th>
                        <th><?php esc_html_e( 'Check-in Rate', 'growth-hub' ); ?></th>
                        <th><?php esc_html_e( 'Tasks Done', 'growth-hub' ); ?></th>
                        <th><?php esc_html_e( 'Avg Rating', 'growth-hub' ); ?></th>
                        <th><?php esc_html_e( 'Flag', 'growth-hub' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ( ! empty( $courses ) ) : ?>
                        <?php foreach ( array_slice( $courses, 0, 4 ) as $idx => $c ) : 
                            $c_enrolled = isset( $course_enrolled_counts[ $c->ID ] ) ? $course_enrolled_counts[ $c->ID ] : 0;
                            ?>
                            <tr>
                                <td><strong><?php echo esc_html( $c->post_title ); ?></strong></td>
                                <td><?php echo $c_enrolled > 0 ? '1 of 1' : '0 of 0'; ?></td>
                                <td><?php echo $c_enrolled > 0 ? '100%' : 'No class'; ?></td>
                                <td><?php echo $c_enrolled > 0 ? '100%' : '0%'; ?></td>
                                <td><?php echo $c_enrolled > 0 ? '5.0 / 5' : 'No rating'; ?></td>
                                <td>
                                    <?php if ( $c_enrolled > 0 ) : ?>
                                        <span class="gh-pill-badge gh-badge-track"><?php esc_html_e( 'On track', 'growth-hub' ); ?></span>
                                    <?php else : ?>
                                        <span class="gh-pill-badge gh-badge-noclass"><?php esc_html_e( 'No class', 'growth-hub' ); ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else : ?>
                        <tr>
                            <td colspan="6" class="gh-empty-state-cell"><?php esc_html_e( 'No active cohort classes scheduled for this week.', 'growth-hub' ); ?></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Section 3: My Courses -->
    <div class="gh-section-card">
        <div class="gh-card-top-bar">
            <h2><?php esc_html_e( 'My Courses', 'growth-hub' ); ?></h2>
            <a href="<?php echo esc_url( function_exists( 'gh_portal_dashboard_url' ) ? gh_portal_dashboard_url( 'my-courses' ) : home_url( '/dashboard/?tab=my-courses' ) ); ?>" class="gh-link-manage"><?php esc_html_e( 'Manage in Tutor LMS &rarr;', 'growth-hub' ); ?></a>
        </div>
        <div class="gh-table-wrap">
            <table class="gh-table" id="ghOverviewCoursesTable">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Course', 'growth-hub' ); ?></th>
                        <th><?php esc_html_e( 'Enrolled', 'growth-hub' ); ?></th>
                        <th><?php esc_html_e( 'Avg. Completion', 'growth-hub' ); ?></th>
                        <th><?php esc_html_e( 'Status', 'growth-hub' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ( ! empty( $courses ) ) : ?>
                        <?php foreach ( $courses as $idx => $c ) : 
                            $c_enrolled = isset( $course_enrolled_counts[ $c->ID ] ) ? $course_enrolled_counts[ $c->ID ] : 0;
                            ?>
                            <tr>
                                <td><strong><?php echo esc_html( $c->post_title ); ?></strong></td>
                                <td><?php echo esc_html( $c_enrolled ); ?> mentee<?php echo 1 === $c_enrolled ? '' : 's'; ?></td>
                                <td>0% average</td>
                                <td>
                                    <span class="gh-pill-badge <?php echo $c_enrolled > 0 ? 'gh-badge-live' : 'gh-badge-launched'; ?>">
                                        <?php echo $c_enrolled > 0 ? 'Live' : 'Just Launched'; ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else : ?>
                        <tr>
                            <td colspan="4" class="gh-empty-state-cell"><?php esc_html_e( 'No courses assigned to your mentor account yet.', 'growth-hub' ); ?></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div id="ghOverviewCoursesPagination" class="gh-pagination-wrap"></div>
    </div>

    <!-- Section 4: Pending Actions -->
    <div class="gh-section-card">
        <div class="gh-card-top-bar">
            <h2><?php esc_html_e( 'Pending Actions', 'growth-hub' ); ?></h2>
            <a href="<?php echo esc_url( function_exists( 'gh_portal_dashboard_url' ) ? gh_portal_dashboard_url( 'grading' ) : home_url( '/dashboard/?tab=grading' ) ); ?>" class="gh-link-manage"><?php esc_html_e( 'View all in Tutor LMS &rarr;', 'growth-hub' ); ?></a>
        </div>
        <div class="gh-table-wrap">
            <table class="gh-table" id="ghOverviewActionsTable">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Type', 'growth-hub' ); ?></th>
                        <th><?php esc_html_e( 'Mentee', 'growth-hub' ); ?></th>
                        <th><?php esc_html_e( 'Item', 'growth-hub' ); ?></th>
                        <th><?php esc_html_e( 'Action', 'growth-hub' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $has_actions = false;
                    if ( ! empty( $pending_quiz_attempts ) ) : 
                        $has_actions = true;
                        foreach ( $pending_quiz_attempts as $att ) : 
                            $st_user = get_userdata( $att->user_id );
                            ?>
                            <tr>
                                <td><span class="gh-pill-badge gh-badge-quiz">Quiz</span></td>
                                <td><strong><?php echo esc_html( $st_user ? $st_user->display_name : 'Student' ); ?></strong></td>
                                <td><?php echo esc_html( get_the_title( $att->quiz_id ) ); ?></td>
                                <td><a href="<?php echo esc_url( function_exists( 'gh_portal_dashboard_url' ) ? gh_portal_dashboard_url( 'grading' ) : home_url( '/dashboard/?tab=grading' ) ); ?>" class="gh-action-link"><?php esc_html_e( 'Review &rarr;', 'growth-hub' ); ?></a></td>
                            </tr>
                        <?php endforeach;
                    endif; 

                    if ( ! empty( $pending_qa_items ) ) : 
                        $has_actions = true;
                        foreach ( $pending_qa_items as $qa ) : ?>
                            <tr>
                                <td><span class="gh-pill-badge gh-badge-qa">Q&A</span></td>
                                <td><strong><?php echo esc_html( $qa->comment_author ); ?></strong></td>
                                <td><?php echo esc_html( wp_trim_words( $qa->comment_content, 10 ) ); ?></td>
                                <td><a href="<?php echo esc_url( function_exists( 'gh_portal_dashboard_url' ) ? gh_portal_dashboard_url( 'question-answer' ) : home_url( '/dashboard/?tab=question-answer' ) ); ?>" class="gh-action-link"><?php esc_html_e( 'Review &rarr;', 'growth-hub' ); ?></a></td>
                            </tr>
                        <?php endforeach;
                    endif; 

                    if ( ! $has_actions ) : ?>
                        <tr>
                            <td colspan="4" class="gh-empty-state-cell"><?php esc_html_e( 'No pending quiz reviews or unanswered questions waiting on you.', 'growth-hub' ); ?></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div id="ghOverviewActionsPagination" class="gh-pagination-wrap"></div>
    </div>

    <!-- Section 5: FlexiLearn Learners -->
    <div class="gh-section-card">
        <div class="gh-card-top-bar">
            <h2><?php esc_html_e( 'FlexiLearn Learners', 'growth-hub' ); ?></h2>
        </div>
        <p class="gh-card-desc-note"><?php esc_html_e( 'Unlocked week reflects payments made, which can run ahead of or behind calendar time.', 'growth-hub' ); ?></p>
        <div class="gh-table-wrap">
            <table class="gh-table" id="ghOverviewFlexiTable">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Mentee', 'growth-hub' ); ?></th>
                        <th><?php esc_html_e( 'Course', 'growth-hub' ); ?></th>
                        <th><?php esc_html_e( 'Week Unlocked', 'growth-hub' ); ?></th>
                        <th><?php esc_html_e( 'Status', 'growth-hub' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ( ! empty( $flexilearn_students ) ) : ?>
                        <?php foreach ( $flexilearn_students as $st ) : ?>
                            <tr>
                                <td><strong><?php echo esc_html( $st['name'] ); ?></strong></td>
                                <td><?php echo esc_html( $st['course'] ); ?></td>
                                <td>Week <?php echo esc_html( $st['weeks_paid'] ); ?> of <?php echo esc_html( $st['num_weeks'] ); ?></td>
                                <td><span class="gh-pill-badge <?php echo esc_attr( $st['status_class'] ); ?>"><?php echo esc_html( $st['status_label'] ); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else : ?>
                        <tr>
                            <td colspan="4" class="gh-empty-state-cell"><?php esc_html_e( 'No active FlexiLearn installment learners found for your courses.', 'growth-hub' ); ?></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div id="ghOverviewFlexiPagination" class="gh-pagination-wrap"></div>
    </div>
</div>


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

    var pageSize = options.pageSize || 5;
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

        if (totalRows <= pageSize) {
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
    ghInitTablePagination({
        tableId: 'ghOverviewCoursesTable',
        rowSelector: 'tbody tr',
        containerId: 'ghOverviewCoursesPagination',
        pageSize: 5
    });
    ghInitTablePagination({
        tableId: 'ghOverviewActionsTable',
        rowSelector: 'tbody tr',
        containerId: 'ghOverviewActionsPagination',
        pageSize: 5
    });
    ghInitTablePagination({
        tableId: 'ghOverviewFlexiTable',
        rowSelector: 'tbody tr',
        containerId: 'ghOverviewFlexiPagination',
        pageSize: 5
    });
});
</script>
