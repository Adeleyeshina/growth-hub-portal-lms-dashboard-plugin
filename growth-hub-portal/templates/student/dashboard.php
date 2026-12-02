<?php
/**
 * Student Dashboard - Main Home Overview Template
 * Role: Student / Offline Learner / Mentee
 * 
 * Features:
 * - Personalized greeting & cohort track banner
 * - 4 Primary Metric Cards: Enrolled Courses, Progress %, Check-in Streak, Lessons Completed
 * - "Continue Learning" Active Course Spotlight Card with Next Lesson action
 * - Next Scheduled Live Class Alert (Google Meet / Zoom direct join)
 * - 2-Column Grid: Upcoming Course Tasks / Quizzes + Weekly Pulse Check-in
 * - Cohort Announcements from Mentor
 * - Admin test preview support (?view=student)
 *
 * Author: Adeleye Shina
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

global $wpdb;

$user_id = get_current_user_id();
$user    = wp_get_current_user();
$display_name = $user_id ? ( $user->display_name ? $user->display_name : $user->user_login ) : 'Student';
$first_name   = $user_id && ! empty( $user->first_name ) ? $user->first_name : ( explode( ' ', $display_name )[0] );

// 1. Resolve Enrolled Courses for this student
$student_enrolled_courses = array();
if ( $user_id && function_exists( 'tutor_utils' ) ) {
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

if ( empty( $student_enrolled_courses ) && $user_id && isset( $wpdb->posts ) ) {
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

// Fallback for Admin previewing student dashboard
if ( empty( $student_enrolled_courses ) && current_user_can( 'administrator' ) ) {
    $any_c = get_posts( array(
        'post_type'      => 'courses',
        'post_status'    => 'publish',
        'posts_per_page' => 4,
    ) );
    if ( ! empty( $any_c ) ) {
        foreach ( $any_c as $ac ) {
            $student_enrolled_courses[ $ac->ID ] = $ac;
        }
    }
}

// Active Selected Course
$req_course_id = isset( $_GET['course_id'] ) ? absint( $_GET['course_id'] ) : 0;
if ( ! $req_course_id || ! isset( $student_enrolled_courses[ $req_course_id ] ) ) {
    $c_keys    = array_keys( $student_enrolled_courses );
    $course_id = ! empty( $c_keys ) ? $c_keys[0] : 0;
} else {
    $course_id = $req_course_id;
}

$active_course_obj = $course_id && isset( $student_enrolled_courses[ $course_id ] ) ? $student_enrolled_courses[ $course_id ] : null;
$course_title      = $active_course_obj ? $active_course_obj->post_title : __( 'No Active Course Enrolled', 'growth-hub' );

// Cohort & Mentor
$cohort = $user_id ? get_user_meta( $user_id, '_gh_cohort', true ) : '';
if ( empty( $cohort ) && $course_id ) {
    $cohort = get_post_meta( $course_id, '_gh_cohort', true );
}
if ( empty( $cohort ) ) {
    $cohort = __( 'Growth Hub Learner', 'growth-hub' );
}

$mentor_name = __( 'Unassigned', 'growth-hub' );
if ( $active_course_obj && ! empty( $active_course_obj->post_author ) ) {
    $author_obj = get_userdata( $active_course_obj->post_author );
    if ( $author_obj ) {
        $mentor_name = $author_obj->display_name ? $author_obj->display_name : $author_obj->user_login;
    }
}

// 2. Metrics Calculation (Strictly Real Counts)
$enrolled_count = count( $student_enrolled_courses );

$overall_progress  = 0;
$completed_lessons = 0;
$total_lessons     = 0;
if ( $course_id && function_exists( 'tutor_utils' ) ) {
    if ( method_exists( tutor_utils(), 'get_course_completed_percent' ) ) {
        $overall_progress = (int) tutor_utils()->get_course_completed_percent( $course_id, $user_id );
    }
    if ( method_exists( tutor_utils(), 'get_completed_lesson_count_by_course' ) ) {
        $completed_lessons = (int) tutor_utils()->get_completed_lesson_count_by_course( $course_id, $user_id );
    }
    if ( method_exists( tutor_utils(), 'get_lesson_count_by_course' ) ) {
        $total_lessons = (int) tutor_utils()->get_lesson_count_by_course( $course_id );
    }
}
if ( $course_id && ! $total_lessons && isset( $wpdb->posts ) ) {
    $topic_lessons = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(l.ID) FROM {$wpdb->posts} l
         INNER JOIN {$wpdb->posts} t ON l.post_parent = t.ID AND t.post_type = 'topics'
         WHERE t.post_parent = %d AND l.post_type = 'lesson' AND l.post_status = 'publish'",
        $course_id
    ) );
    $direct_lessons = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_parent = %d AND post_type = 'lesson' AND post_status = 'publish'",
        $course_id
    ) );
    $total_lessons = $topic_lessons + $direct_lessons;
}
if ( $course_id && ! $completed_lessons && isset( $wpdb->comments ) ) {
    $db_completed = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(DISTINCT c.comment_post_ID) FROM {$wpdb->comments} c
         INNER JOIN {$wpdb->posts} l ON c.comment_post_ID = l.ID
         LEFT JOIN {$wpdb->posts} t ON l.post_parent = t.ID AND t.post_type = 'topics'
         WHERE c.user_id = %d
           AND c.comment_type = 'tutor_lesson_completed'
           AND ( t.post_parent = %d OR l.post_parent = %d )",
        $user_id,
        $course_id,
        $course_id
    ) );
    if ( $db_completed > 0 ) {
        $completed_lessons = $db_completed;
    }
}
if ( ! $completed_lessons && $overall_progress > 0 && $total_lessons > 0 ) {
    $completed_lessons = (int) round( ( $overall_progress / 100 ) * $total_lessons );
}

// Check-in Streak (Real meta, 0 when unset)
$streak_weeks = $user_id ? max( 0, (int) get_user_meta( $user_id, '_gh_checkin_streak', true ) ) : 0;

// Active Cohort Week
$fl_paid = $course_id ? (int) get_user_meta( $user_id, '_gh_fl_weeks_paid_' . $course_id, true ) : 0;
$current_week = $fl_paid > 0 ? $fl_paid : 1;

// 3. Next Lesson Link & Real Next Lesson Title
$continue_url = $course_id
    ? get_permalink( $course_id )
    : ( function_exists( 'gh_portal_dashboard_url' ) ? gh_portal_dashboard_url( 'my-courses', array( 'view' => 'student' ) ) : home_url( '/courses/' ) );

$next_lesson_title = $course_id
    ? __( 'Open your course curriculum to view upcoming lessons', 'growth-hub' )
    : __( 'Enroll in a course track to begin learning', 'growth-hub' );

if ( $course_id ) {
    $target_lesson_id = 0;
    if ( function_exists( 'tutor_utils' ) ) {
        if ( method_exists( tutor_utils(), 'get_course_first_lesson' ) ) {
            $fl = tutor_utils()->get_course_first_lesson( $course_id );
            if ( $fl ) {
                $target_lesson_id = is_object( $fl ) ? $fl->ID : (int) $fl;
            }
        }
        if ( ! $target_lesson_id && method_exists( tutor_utils(), 'get_first_lesson' ) ) {
            $fl = tutor_utils()->get_first_lesson( $course_id );
            if ( $fl ) {
                $target_lesson_id = is_object( $fl ) ? $fl->ID : (int) $fl;
            }
        }
    }

    if ( ! $target_lesson_id && isset( $wpdb->posts ) ) {
        $ordered_lessons = $wpdb->get_col( $wpdb->prepare(
            "SELECT l.ID FROM {$wpdb->posts} l
             INNER JOIN {$wpdb->posts} t ON l.post_parent = t.ID AND t.post_type = 'topics'
             WHERE t.post_parent = %d AND l.post_type = 'lesson' AND l.post_status = 'publish'
             ORDER BY t.menu_order ASC, l.menu_order ASC, l.ID ASC",
            $course_id
        ) );
        if ( empty( $ordered_lessons ) ) {
            $ordered_lessons = $wpdb->get_col( $wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts}
                 WHERE post_parent = %d AND post_type = 'lesson' AND post_status = 'publish'
                 ORDER BY menu_order ASC, ID ASC",
                $course_id
            ) );
        }
        if ( ! empty( $ordered_lessons ) ) {
            if ( $overall_progress > 0 && function_exists( 'tutor_utils' ) && method_exists( tutor_utils(), 'is_completed_lesson' ) ) {
                foreach ( $ordered_lessons as $lid ) {
                    if ( ! tutor_utils()->is_completed_lesson( (int) $lid, $user_id ) ) {
                        $target_lesson_id = (int) $lid;
                        break;
                    }
                }
            }
            if ( ! $target_lesson_id ) {
                $target_lesson_id = (int) $ordered_lessons[0];
            }
        }
    }

    if ( ! $target_lesson_id && isset( $wpdb->posts ) ) {
        $first_item = $wpdb->get_var( $wpdb->prepare(
            "SELECT l.ID FROM {$wpdb->posts} l
             INNER JOIN {$wpdb->posts} t ON l.post_parent = t.ID AND t.post_type = 'topics'
             WHERE t.post_parent = %d AND l.post_type IN ('lesson', 'tutor_quiz', 'tutor_assignments') AND l.post_status = 'publish'
             ORDER BY t.menu_order ASC, l.menu_order ASC, l.ID ASC LIMIT 1",
            $course_id
        ) );
        if ( $first_item ) {
            $target_lesson_id = (int) $first_item;
        }
    }

    if ( $target_lesson_id ) {
        $lesson_obj = get_post( $target_lesson_id );
        if ( $lesson_obj && ! empty( $lesson_obj->post_title ) ) {
            $next_lesson_title = $lesson_obj->post_title;
        }
        $lesson_link = get_permalink( $target_lesson_id );
        if ( $lesson_link ) {
            $continue_url = $lesson_link;
        }
    }
}

// 4. Upcoming Live Classes
$upcoming_live = array();
if ( $course_id ) {
    $live_posts = get_posts( array(
        'post_type'      => 'gh_live_classes',
        'post_status'    => 'publish',
        'posts_per_page' => 2,
        'meta_query'     => array(
            array(
                'key'     => '_gh_course_id',
                'value'   => $course_id,
                'compare' => '=',
            ),
        ),
    ) );
    if ( ! empty( $live_posts ) ) {
        foreach ( $live_posts as $lp ) {
            $meet_url = get_post_meta( $lp->ID, '_gh_meeting_url', true );
            $meet_time= get_post_meta( $lp->ID, '_gh_class_time', true );
            $meet_date= get_post_meta( $lp->ID, '_gh_class_date', true );
            $upcoming_live[] = array(
                'title' => $lp->post_title,
                'date'  => ! empty( $meet_date ) ? date( 'D, M j', strtotime( $meet_date ) ) : 'This Saturday',
                'time'  => ! empty( $meet_time ) ? $meet_time : '10:00 AM WAT',
                'url'   => ! empty( $meet_url ) ? $meet_url : '#',
            );
        }
    }
}

// 5. Recent Announcements
$announcements = array();
if ( $course_id ) {
    $ann_posts = get_posts( array(
        'post_type'      => 'tutor_announcements',
        'post_status'    => 'publish',
        'posts_per_page' => 2,
        'post_parent'    => $course_id,
    ) );
    if ( ! empty( $ann_posts ) ) {
        foreach ( $ann_posts as $ap ) {
            $announcements[] = array(
                'title' => $ap->post_title,
                'desc'  => wp_trim_words( $ap->post_content, 20 ),
                'date'  => get_the_date( 'M j', $ap->ID ),
            );
        }
    }
}
?>

<div class="gh-student-dash-container">
    <!-- Welcome Header Banner -->
    <div class="gh-student-welcome-banner">
        <div class="gh-welcome-text">
            <span class="gh-welcome-tag"><?php echo esc_html( strtoupper( $cohort ) ); ?></span>
            <h1 class="gh-welcome-title"><?php printf( esc_html__( 'Welcome back, %s 👋', 'growth-hub' ), esc_html( $first_name ) ); ?></h1>
            <p class="gh-welcome-subtitle"><?php esc_html_e( 'Keep up the momentum! Here is your learning progress, upcoming live sessions, and weekly check-in.', 'growth-hub' ); ?></p>
        </div>

        <?php if ( count( $student_enrolled_courses ) > 1 ) : ?>
            <div class="gh-course-switch-wrap">
                <form method="get" action="">
                    <input type="hidden" name="tab" value="index" />
                    <?php if ( isset( $_GET['view'] ) ) : ?>
                        <input type="hidden" name="view" value="<?php echo esc_attr( sanitize_text_field( $_GET['view'] ) ); ?>" />
                    <?php endif; ?>
                    <select name="course_id" onchange="this.form.submit()" class="gh-custom-select">
                        <?php foreach ( $student_enrolled_courses as $c_item ) : ?>
                            <option value="<?php echo esc_attr( $c_item->ID ); ?>" <?php selected( $c_item->ID, $course_id ); ?>>
                                <?php echo esc_html( $c_item->post_title ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <!-- 4 Key Metric Stat Cards -->
    <div class="gh-stats-grid">
        <div class="gh-stat-card">
            <div class="gh-stat-icon-wrap" style="background: rgba(99, 47, 209, 0.1); color: #632FD1;">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path>
                    <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path>
                </svg>
            </div>
            <div class="gh-stat-info">
                <span class="gh-stat-label"><?php esc_html_e( 'Enrolled Courses', 'growth-hub' ); ?></span>
                <span class="gh-stat-value"><?php echo esc_html( $enrolled_count ); ?> <?php echo $enrolled_count === 1 ? 'Track' : 'Tracks'; ?></span>
            </div>
        </div>

        <div class="gh-stat-card">
            <div class="gh-stat-icon-wrap" style="background: rgba(16, 185, 129, 0.12); color: #10B981;">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"></circle>
                    <polyline points="12 6 12 12 14 14"></polyline>
                </svg>
            </div>
            <div class="gh-stat-info">
                <span class="gh-stat-label"><?php esc_html_e( 'Course Completion', 'growth-hub' ); ?></span>
                <span class="gh-stat-value" style="color: #10B981;"><?php echo esc_html( $overall_progress ); ?>%</span>
            </div>
        </div>

        <div class="gh-stat-card">
            <div class="gh-stat-icon-wrap" style="background: rgba(245, 158, 11, 0.12); color: #D97706;">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.38-.5-2-1-3-1.072-2.143-.224-4.054 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.153.433-2.294 1-3a2.5 2.5 0 0 0 2.5 2.5z"></path>
                </svg>
            </div>
            <div class="gh-stat-info">
                <span class="gh-stat-label"><?php esc_html_e( 'Check-in Streak', 'growth-hub' ); ?></span>
                <span class="gh-stat-value" style="color: #D97706;"><?php echo esc_html( $streak_weeks ); ?> <?php echo $streak_weeks === 1 ? 'Week' : 'Weeks'; ?> 🔥</span>
            </div>
        </div>

        <div class="gh-stat-card">
            <div class="gh-stat-icon-wrap" style="background: rgba(79, 70, 229, 0.1); color: #4F46E5;">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="9 11 12 14 22 4"></polyline>
                    <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>
                </svg>
            </div>
            <div class="gh-stat-info">
                <span class="gh-stat-label"><?php esc_html_e( 'Completed Lessons', 'growth-hub' ); ?></span>
                <span class="gh-stat-value" style="color: #4F46E5;"><?php echo esc_html( $completed_lessons . ' of ' . $total_lessons ); ?></span>
            </div>
        </div>
    </div>

    <!-- Active Course Hero Card (Continue Learning) -->
    <div class="gh-continue-learning-card">
        <div class="gh-continue-content">
            <div class="gh-continue-badge">
                <span class="gh-dot-active"></span>
                <span><?php esc_html_e( 'In Progress &middot; Active Track', 'growth-hub' ); ?></span>
            </div>
            <h2 class="gh-continue-title" id="activeCourseTitle" style="color: #FFFFFF !important;"><?php echo esc_html( $course_title ); ?></h2>
            <p class="gh-continue-next">
                <strong><?php esc_html_e( 'Next Lesson:', 'growth-hub' ); ?></strong> <?php echo esc_html( $next_lesson_title ); ?>
            </p>

            <div class="gh-progress-bar-wrap">
                <div class="gh-progress-bar-track">
                    <div class="gh-progress-bar-fill" style="width: <?php echo esc_attr( $overall_progress ); ?>%;"></div>
                </div>
                <div class="gh-progress-meta">
                    <span><?php printf( esc_html__( '%d of %d lessons completed', 'growth-hub' ), $completed_lessons, $total_lessons ); ?></span>
                    <strong><?php echo esc_html( $overall_progress ); ?>%</strong>
                </div>
            </div>
        </div>

        <div class="gh-continue-action">
            <a href="<?php echo esc_url( $continue_url ); ?>" class="gh-btn-continue">
                <span><?php esc_html_e( 'Continue Learning', 'growth-hub' ); ?></span>
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="5" y1="12" x2="19" y2="12"></line>
                    <polyline points="12 5 19 12 12 19"></polyline>
                </svg>
            </a>
            <span class="gh-mentor-info">
                <?php printf( esc_html__( 'Mentor: %s', 'growth-hub' ), '<strong>' . esc_html( $mentor_name ) . '</strong>' ); ?>
            </span>
        </div>
    </div>

    <!-- 2-Column Split: Next Live Class & Weekly Pulse Check-in -->
    <div class="gh-student-split-grid">
        <!-- Next Live Class Card -->
        <div class="gh-card-box">
            <div class="gh-card-box-header">
                <div class="gh-header-icon-title">
                    <div class="gh-mini-icon" style="background: rgba(99, 47, 209, 0.1); color: #632FD1;">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <polygon points="23 7 16 12 23 17 23 7"></polygon>
                            <rect x="1" y="5" width="15" height="14" rx="2" ry="2"></rect>
                        </svg>
                    </div>
                    <h3><?php esc_html_e( 'Upcoming Live Class', 'growth-hub' ); ?></h3>
                </div>
                <span class="gh-badge-live"><?php esc_html_e( 'Cohort Session', 'growth-hub' ); ?></span>
            </div>

            <?php if ( ! empty( $upcoming_live ) ) : 
                $session = $upcoming_live[0];
                ?>
                <div class="gh-live-session-info">
                    <h4 class="gh-live-topic"><?php echo esc_html( $session['title'] ); ?></h4>
                    <div class="gh-live-meta-row">
                        <div class="gh-meta-item">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#6B7280" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                                <line x1="16" y1="2" x2="16" y2="6"></line>
                                <line x1="8" y1="2" x2="8" y2="6"></line>
                                <line x1="3" y1="10" x2="21" y2="10"></line>
                            </svg>
                            <span><?php echo esc_html( $session['date'] ); ?></span>
                        </div>
                        <div class="gh-meta-item">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#6B7280" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="10"></circle>
                                <polyline points="12 6 12 12 16 14"></polyline>
                            </svg>
                            <span><?php echo esc_html( $session['time'] ); ?></span>
                        </div>
                    </div>
                </div>

                <div class="gh-card-footer-action">
                    <a href="<?php echo esc_url( $session['url'] ); ?>" target="_blank" rel="noopener noreferrer" class="gh-btn-join-live">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <polygon points="5 3 19 12 5 21 5 3"></polygon>
                        </svg>
                        <span><?php esc_html_e( 'Join Live Session', 'growth-hub' ); ?></span>
                    </a>
                </div>
            <?php else : ?>
                <div class="gh-live-session-info">
                    <h4 class="gh-live-topic"><?php esc_html_e( 'No Live Session Scheduled Yet', 'growth-hub' ); ?></h4>
                    <p style="color: #6B7280; font-size: 13.5px; margin: 6px 0 12px;">
                        <?php esc_html_e( 'Upcoming live classes and meeting links scheduled by your mentor will appear here.', 'growth-hub' ); ?>
                    </p>
                </div>
                <div class="gh-card-footer-action">
                    <a href="<?php echo esc_url( function_exists( 'gh_portal_dashboard_url' ) ? gh_portal_dashboard_url( 'live-classes', array( 'view' => 'student' ) ) : add_query_arg( array( 'tab' => 'live-classes', 'view' => 'student' ) ) ); ?>" class="gh-btn-secondary" style="width: 100%; text-align: center; justify-content: center;">
                        <?php esc_html_e( 'View Class Schedule', 'growth-hub' ); ?>
                    </a>
                </div>
            <?php endif; ?>
        </div>

        <!-- Weekly Pulse & Attendance Card -->
        <div class="gh-card-box">
            <div class="gh-card-box-header">
                <div class="gh-header-icon-title">
                    <div class="gh-mini-icon" style="background: rgba(16, 185, 129, 0.1); color: #10B981;">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                            <polyline points="22 4 12 14.01 9 11.01"></polyline>
                        </svg>
                    </div>
                    <h3><?php esc_html_e( 'Weekly Attendance Pulse', 'growth-hub' ); ?></h3>
                </div>
                <span class="gh-badge-week"><?php printf( esc_html__( 'Week %d', 'growth-hub' ), $current_week ); ?></span>
            </div>

            <div class="gh-pulse-summary">
                <p class="gh-pulse-desc">
                    <?php esc_html_e( 'Check in for your attended sessions and submit your weekly pulse rating so your mentor knows how you are progressing.', 'growth-hub' ); ?>
                </p>
                <div class="gh-pulse-status-badge">
                    <span class="gh-dot-green"></span>
                    <span><?php echo $streak_weeks > 0 ? sprintf( esc_html__( 'Streak Active: %d Consecutive Weeks', 'growth-hub' ), $streak_weeks ) : esc_html__( 'Ready for your weekly check-in', 'growth-hub' ); ?></span>
                </div>
            </div>

            <div class="gh-card-footer-action">
                <a href="<?php echo esc_url( function_exists( 'gh_portal_dashboard_url' ) ? gh_portal_dashboard_url( 'weekly-check-in', array( 'view' => 'student' ) ) : add_query_arg( array( 'tab' => 'weekly-check-in', 'view' => 'student' ) ) ); ?>" class="gh-btn-checkin-action">
                    <span><?php esc_html_e( 'Complete Weekly Check-in', 'growth-hub' ); ?></span>
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="5" y1="12" x2="19" y2="12"></line>
                        <polyline points="12 5 19 12 12 19"></polyline>
                    </svg>
                </a>
            </div>
        </div>
    </div>

    <!-- Recent Announcements Section -->
    <div class="gh-card-box" style="margin-top: 24px;">
        <div class="gh-card-box-header">
            <div class="gh-header-icon-title">
                <div class="gh-mini-icon" style="background: rgba(245, 158, 11, 0.1); color: #D97706;">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                        <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                    </svg>
                </div>
                <h3><?php esc_html_e( 'Cohort Announcements', 'growth-hub' ); ?></h3>
            </div>
        </div>

        <div class="gh-announcements-list">
            <?php if ( ! empty( $announcements ) ) : ?>
                <?php foreach ( $announcements as $ann ) : ?>
                    <div class="gh-announcement-item">
                        <div class="gh-ann-content">
                            <h4 class="gh-ann-title"><?php echo esc_html( $ann['title'] ); ?></h4>
                            <p class="gh-ann-desc"><?php echo esc_html( $ann['desc'] ); ?></p>
                        </div>
                        <span class="gh-ann-date"><?php echo esc_html( $ann['date'] ); ?></span>
                    </div>
                <?php endforeach; ?>
            <?php else : ?>
                <div class="gh-announcement-item">
                    <div class="gh-ann-content">
                        <h4 class="gh-ann-title"><?php esc_html_e( 'No Cohort Announcements Yet', 'growth-hub' ); ?></h4>
                        <p class="gh-ann-desc"><?php esc_html_e( 'Updates and cohort notices published by your mentor will appear here.', 'growth-hub' ); ?></p>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
.gh-student-dash-container {
    max-width: 1320px;
    margin: 0 auto;
    padding-bottom: 60px;
    width: 100%;
    box-sizing: border-box;
    display: flex;
    flex-direction: column;
    gap: 24px;
    font-family: 'Lato', -apple-system, BlinkMacSystemFont, sans-serif !important;
    color: #1B1240 !important;
}

/* Welcome Header Banner */
.gh-student-welcome-banner {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 20px;
    flex-wrap: wrap;
    background: #FFFFFF;
    border: 1px solid #EBE7F7;
    border-radius: 20px;
    padding: 28px 32px;
    box-shadow: 0 4px 16px rgba(27, 18, 64, 0.03);
}

.gh-welcome-tag {
    display: inline-block;
    background: #F4F1FB;
    color: #632FD1;
    font-size: 11.5px;
    font-weight: 700;
    letter-spacing: 0.8px;
    padding: 4px 12px;
    border-radius: 999px;
    margin-bottom: 8px;
}

.gh-welcome-title {
    font-family: 'Poppins', sans-serif !important;
    font-size: 26px !important;
    font-weight: 700 !important;
    color: #1B1240 !important;
    margin: 0 0 6px 0 !important;
    line-height: 1.2 !important;
}

.gh-welcome-subtitle {
    color: #6B7280 !important;
    font-size: 14px !important;
    margin: 0 !important;
    line-height: 1.5 !important;
    max-width: 640px;
}

/* Continue Learning Spotlight Hero Card */
.gh-continue-learning-card {
    background: linear-gradient(135deg, #1B1240 0%, #291A54 100%);
    color: #FFFFFF !important;
    border-radius: 20px;
    padding: 32px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 30px;
    box-shadow: 0 10px 30px rgba(27, 18, 64, 0.15);
    flex-wrap: wrap;
}

.gh-continue-content {
    flex: 1 1 auto;
    max-width: 650px;
    min-width: 0;
}

.gh-continue-badge {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: rgba(255, 255, 255, 0.12);
    padding: 4px 12px;
    border-radius: 999px;
    font-size: 11.5px;
    font-weight: 600;
    margin-bottom: 12px;
    color: #D8D2EE;
}

.gh-dot-active {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #10B981;
    display: inline-block;
    box-shadow: 0 0 8px #10B981;
}

/* Course Title - High Contrast Crisp White */
.gh-portal-wrapper .gh-continue-learning-card h2,
.gh-portal-wrapper .gh-continue-title,
.gh-continue-learning-card h2,
.gh-continue-title,
#activeCourseTitle {
    font-family: 'Poppins', sans-serif !important;
    font-size: 22px !important;
    font-weight: 700 !important;
    color: #FFFFFF !important;
    margin: 0 0 8px 0 !important;
    line-height: 1.3 !important;
    text-shadow: 0 1px 2px rgba(0, 0, 0, 0.25) !important;
}

.gh-continue-next {
    color: #D2CBED !important;
    font-size: 14px !important;
    margin: 0 0 20px 0 !important;
}

.gh-continue-next strong {
    color: #FFFFFF;
}

.gh-progress-bar-wrap {
    width: 100%;
    max-width: 520px;
}

.gh-progress-bar-track {
    width: 100%;
    height: 8px;
    background: rgba(255, 255, 255, 0.18);
    border-radius: 999px;
    overflow: hidden;
    margin-bottom: 8px;
}

.gh-progress-bar-fill {
    height: 100%;
    background: linear-gradient(90deg, #10B981 0%, #34D399 100%);
    border-radius: 999px;
    transition: width 0.4s ease;
}

.gh-progress-meta {
    display: flex;
    justify-content: space-between;
    font-size: 12.5px;
    color: #B3A8DE;
}

.gh-progress-meta strong {
    color: #10B981;
}

.gh-continue-action {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 12px;
    flex-shrink: 0;
}

.gh-btn-continue {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    background: #632FD1;
    color: #FFFFFF !important;
    font-family: 'Poppins', sans-serif !important;
    font-weight: 600 !important;
    font-size: 14.5px !important;
    padding: 14px 28px !important;
    border-radius: 14px !important;
    text-decoration: none !important;
    transition: all 0.2s ease !important;
    box-shadow: 0 6px 20px rgba(99, 47, 209, 0.35);
}

.gh-btn-continue:hover {
    background: #5224B8 !important;
    transform: translateY(-2px);
    box-shadow: 0 8px 24px rgba(99, 47, 209, 0.45);
}

.gh-mentor-info {
    font-size: 12px;
    color: #B3A8DE;
}

.gh-mentor-info strong {
    color: #FFFFFF;
}

/* 2-Column Split Grid */
.gh-student-split-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 24px;
}

.gh-card-box {
    background: #FFFFFF;
    border: 1px solid #EBE7F7;
    border-radius: 18px;
    padding: 24px;
    box-shadow: 0 2px 10px rgba(27, 18, 64, 0.03);
    display: flex;
    flex-direction: column;
    justify-content: space-between;
}

.gh-card-box-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 16px;
}

.gh-header-icon-title {
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 0;
    flex: 1 1 auto;
}

.gh-header-icon-title h3 {
    font-family: 'Poppins', sans-serif !important;
    font-size: 16px !important;
    font-weight: 700 !important;
    color: #1B1240 !important;
    margin: 0 !important;
    line-height: 1.3 !important;
    word-break: break-word !important;
}

.gh-mini-icon {
    width: 34px;
    height: 34px;
    border-radius: 9px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.gh-badge-live {
    background: rgba(99, 47, 209, 0.1);
    color: #632FD1;
    font-size: 11px;
    font-weight: 700;
    padding: 3px 10px;
    border-radius: 999px;
    white-space: nowrap !important;
    flex-shrink: 0 !important;
}

.gh-badge-week {
    background: rgba(16, 185, 129, 0.12);
    color: #10B981;
    font-size: 11px;
    font-weight: 700;
    padding: 3px 10px;
    border-radius: 999px;
    white-space: nowrap !important;
    flex-shrink: 0 !important;
}

.gh-live-session-info {
    margin-bottom: 20px;
}

.gh-live-topic {
    font-family: 'Poppins', sans-serif !important;
    font-size: 15px !important;
    font-weight: 600 !important;
    color: #1B1240 !important;
    margin: 0 0 10px 0 !important;
    line-height: 1.4 !important;
}

.gh-live-meta-row {
    display: flex;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
}

.gh-meta-item {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 13px;
    color: #6B7280;
}

.gh-btn-join-live {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    background: #632FD1;
    color: #FFFFFF !important;
    font-family: 'Poppins', sans-serif;
    font-weight: 600;
    font-size: 13.5px;
    padding: 12px 20px;
    border-radius: 12px;
    text-decoration: none;
    width: 100%;
    transition: all 0.2s ease;
    box-sizing: border-box;
}

.gh-btn-join-live:hover {
    background: #5224B8;
}

.gh-pulse-summary {
    margin-bottom: 20px;
}

.gh-pulse-desc {
    color: #6B7280;
    font-size: 13.5px;
    margin: 0 0 12px 0;
    line-height: 1.5;
}

.gh-pulse-status-badge {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: #F4FBF7;
    border: 1px solid #A7F3D0;
    padding: 6px 14px;
    border-radius: 10px;
    font-size: 12.5px;
    font-weight: 600;
    color: #065F46;
}

.gh-dot-green {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #10B981;
}

.gh-btn-checkin-action {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    background: #1B1240;
    color: #FFFFFF !important;
    font-family: 'Poppins', sans-serif;
    font-weight: 600;
    font-size: 13.5px;
    padding: 12px 20px;
    border-radius: 12px;
    text-decoration: none;
    width: 100%;
    transition: all 0.2s ease;
    box-sizing: border-box;
}

.gh-btn-checkin-action:hover {
    background: #2D1F60;
}

/* Announcements List */
.gh-announcements-list {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.gh-announcement-item {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 16px;
    padding: 14px 18px;
    background: #F8F7FC;
    border-radius: 12px;
    border: 1px solid #EBE7F7;
}

.gh-ann-title {
    font-family: 'Poppins', sans-serif !important;
    font-size: 14px !important;
    font-weight: 600 !important;
    color: #1B1240 !important;
    margin: 0 0 4px 0 !important;
}

.gh-ann-desc {
    color: #6B7280 !important;
    font-size: 13px !important;
    margin: 0 !important;
    line-height: 1.4 !important;
}

.gh-ann-date {
    font-size: 12px;
    font-weight: 600;
    color: #8C82B5;
    white-space: nowrap;
}

@media (max-width: 1024px) {
    .gh-continue-learning-card {
        flex-direction: column;
        align-items: stretch;
        gap: 20px;
        padding: 26px 22px;
    }
    .gh-continue-content {
        flex: 0 1 auto;
        width: 100%;
        max-width: 100%;
    }
    .gh-continue-action {
        flex-direction: column;
        align-items: stretch;
        gap: 12px;
        width: 100%;
        margin-top: 4px;
    }
    .gh-btn-continue {
        width: 100%;
        justify-content: center;
    }
    .gh-mentor-info {
        text-align: center;
    }
    .gh-student-split-grid {
        grid-template-columns: 1fr;
        gap: 18px;
    }
}

@media (max-width: 768px) {
    .gh-student-welcome-banner {
        padding: 18px;
    }
    .gh-welcome-title {
        font-size: 20px !important;
    }
    .gh-continue-learning-card {
        padding: 20px 16px;
        gap: 18px;
        border-radius: 16px;
    }
    .gh-continue-title {
        font-size: 18px !important;
        line-height: 1.35 !important;
    }
    .gh-card-box {
        padding: 18px 16px;
        border-radius: 16px;
    }
    .gh-announcement-item {
        flex-direction: column;
        gap: 6px;
    }
}
</style>

