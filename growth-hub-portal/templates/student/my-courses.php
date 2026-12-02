<?php
/**
 * Student Portal - Enrolled Courses Template (Build 5)
 *
 * Provides enrolled students with a dedicated overview of their academic tracks,
 * lesson completion rates, next milestones, and direct one-click access into
 * the Tutor LMS lesson player.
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

// Fallback for Admin previewing student courses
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

// 2. Compute Aggregate Metrics
$total_enrolled = count( $student_enrolled_courses );
$in_progress_count = 0;
$completed_count   = 0;
$total_progress_sum = 0;

$courses_data = array();

foreach ( $student_enrolled_courses as $c_id => $c_post ) {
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

    // Real lesson count lookup via WordPress DB when Tutor helper returns 0
    if ( ! $total_lessons && isset( $wpdb->posts ) ) {
        // Tutor LMS stores lessons under topics (topics -> lessons)
        $topic_lessons = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(l.ID) FROM {$wpdb->posts} l
             INNER JOIN {$wpdb->posts} t ON l.post_parent = t.ID AND t.post_type = 'topics'
             WHERE t.post_parent = %d AND l.post_type = 'lesson' AND l.post_status = 'publish'",
            $c_id
        ) );
        // Also check any direct child lessons
        $direct_lessons = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_parent = %d AND post_type = 'lesson' AND post_status = 'publish'",
            $c_id
        ) );
        $total_lessons = $topic_lessons + $direct_lessons;
    }
    if ( ! $completed_lessons && isset( $wpdb->comments ) ) {
        $db_completed = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT c.comment_post_ID) FROM {$wpdb->comments} c
             INNER JOIN {$wpdb->posts} l ON c.comment_post_ID = l.ID
             LEFT JOIN {$wpdb->posts} t ON l.post_parent = t.ID AND t.post_type = 'topics'
             WHERE c.user_id = %d
               AND c.comment_type = 'tutor_lesson_completed'
               AND ( t.post_parent = %d OR l.post_parent = %d )",
            $user_id,
            $c_id,
            $c_id
        ) );
        if ( $db_completed > 0 ) {
            $completed_lessons = $db_completed;
        }
    }
    if ( ! $completed_lessons && $percent > 0 && $total_lessons > 0 ) {
        $completed_lessons = (int) round( ( $percent / 100 ) * $total_lessons );
    } elseif ( ! $percent && $completed_lessons > 0 && $total_lessons > 0 ) {
        $percent = (int) round( ( $completed_lessons / $total_lessons ) * 100 );
    }

    $percent = min( 100, max( 0, $percent ) );
    $total_progress_sum += $percent;

    if ( $percent >= 100 ) {
        $status_key = 'completed';
        $status_label = __( 'Completed', 'growth-hub' );
        $completed_count++;
    } elseif ( $percent > 0 ) {
        $status_key = 'in-progress';
        $status_label = __( 'In Progress', 'growth-hub' );
        $in_progress_count++;
    } else {
        $status_key = 'not-started';
        $status_label = __( 'Not Started', 'growth-hub' );
    }

    // Cohort metadata
    $cohort = get_post_meta( $c_id, '_gh_cohort', true );
    if ( empty( $cohort ) ) {
        $cohort = get_user_meta( $user_id, '_gh_cohort', true );
    }
    if ( empty( $cohort ) ) {
        $cohort = __( 'Growth Hub Track', 'growth-hub' );
    }

    // Mentor / Author
    $mentor_name = 'The Growth Hub';
    if ( ! empty( $c_post->post_author ) ) {
        $author_obj = get_userdata( $c_post->post_author );
        if ( $author_obj && ! empty( $author_obj->display_name ) ) {
            $mentor_name = $author_obj->display_name;
        }
    }

    // Robust Thumbnail Resolution (Tutor LMS + WordPress attachments)
    $thumb_url = '';
    if ( function_exists( 'get_tutor_course_thumbnail_src' ) ) {
        $src = get_tutor_course_thumbnail_src( 'medium_large', $c_id );
        if ( $src ) {
            $thumb_url = $src;
        }
    }
    if ( empty( $thumb_url ) && function_exists( 'has_post_thumbnail' ) && has_post_thumbnail( $c_id ) ) {
        $thumb_url = get_the_post_thumbnail_url( $c_id, 'medium_large' );
        if ( empty( $thumb_url ) ) {
            $thumb_url = get_the_post_thumbnail_url( $c_id, 'full' );
        }
    }
    if ( empty( $thumb_url ) ) {
        $thumb_id = get_post_meta( $c_id, '_thumbnail_id', true );
        if ( $thumb_id ) {
            $thumb_url = wp_get_attachment_image_url( $thumb_id, 'medium_large' );
        }
    }
    if ( empty( $thumb_url ) ) {
        $tutor_img_id = get_post_meta( $c_id, '_tutor_course_image', true );
        if ( $tutor_img_id ) {
            $thumb_url = wp_get_attachment_image_url( $tutor_img_id, 'medium_large' );
        }
    }

    // Continue / Course Link -> Direct into Lesson Video Player / Classroom
    $course_url   = get_permalink( $c_id );
    $target_lesson_id = 0;

    if ( function_exists( 'tutor_utils' ) ) {
        if ( method_exists( tutor_utils(), 'get_course_first_lesson' ) ) {
            $fl = tutor_utils()->get_course_first_lesson( $c_id );
            if ( $fl ) {
                $target_lesson_id = is_object( $fl ) ? $fl->ID : (int) $fl;
            }
        }
        if ( ! $target_lesson_id && method_exists( tutor_utils(), 'get_first_lesson' ) ) {
            $fl = tutor_utils()->get_first_lesson( $c_id );
            if ( $fl ) {
                $target_lesson_id = is_object( $fl ) ? $fl->ID : (int) $fl;
            }
        }
    }

    // Direct DB Topic-joined Lesson Resolution (guarantees lesson player opens)
    if ( ! $target_lesson_id && isset( $wpdb->posts ) ) {
        $all_lessons = $wpdb->get_col( $wpdb->prepare(
            "SELECT l.ID FROM {$wpdb->posts} l
             INNER JOIN {$wpdb->posts} t ON l.post_parent = t.ID AND t.post_type = 'topics'
             WHERE t.post_parent = %d AND l.post_type = 'lesson' AND l.post_status = 'publish'
             ORDER BY t.menu_order ASC, l.menu_order ASC, l.ID ASC",
            $c_id
        ) );
        if ( empty( $all_lessons ) ) {
            $all_lessons = $wpdb->get_col( $wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts}
                 WHERE post_parent = %d AND post_type = 'lesson' AND post_status = 'publish'
                 ORDER BY menu_order ASC, ID ASC",
                $c_id
            ) );
        }
        if ( ! empty( $all_lessons ) ) {
            if ( $percent > 0 && function_exists( 'tutor_utils' ) && method_exists( tutor_utils(), 'is_completed_lesson' ) ) {
                foreach ( $all_lessons as $lid ) {
                    if ( ! tutor_utils()->is_completed_lesson( (int) $lid, $user_id ) ) {
                        $target_lesson_id = (int) $lid;
                        break;
                    }
                }
            }
            if ( ! $target_lesson_id ) {
                $target_lesson_id = (int) $all_lessons[0];
            }
        }
    }

    // Fallback: check quizzes or assignments if course has no text/video lessons
    if ( ! $target_lesson_id && isset( $wpdb->posts ) ) {
        $first_item = $wpdb->get_var( $wpdb->prepare(
            "SELECT l.ID FROM {$wpdb->posts} l
             INNER JOIN {$wpdb->posts} t ON l.post_parent = t.ID AND t.post_type = 'topics'
             WHERE t.post_parent = %d AND l.post_type IN ('lesson', 'tutor_quiz', 'tutor_assignments') AND l.post_status = 'publish'
             ORDER BY t.menu_order ASC, l.menu_order ASC, l.ID ASC LIMIT 1",
            $c_id
        ) );
        if ( $first_item ) {
            $target_lesson_id = (int) $first_item;
        }
    }

    $continue_url = $target_lesson_id ? get_permalink( $target_lesson_id ) : $course_url;

    $courses_data[] = array(
        'id'                => $c_id,
        'title'             => $c_post->post_title,
        'url'               => $course_url,
        'continue_url'      => $continue_url,
        'thumb_url'         => $thumb_url,
        'cohort'            => $cohort,
        'mentor'            => $mentor_name,
        'percent'           => $percent,
        'completed_lessons' => $completed_lessons,
        'total_lessons'     => $total_lessons,
        'status_key'        => $status_key,
        'status_label'      => $status_label,
    );
}

$avg_progress = $total_enrolled > 0 ? (int) round( $total_progress_sum / $total_enrolled ) : 0;
?>

<div class="gh-student-courses-canvas">
    <!-- Header Banner -->
    <div class="gh-student-header-box">
        <div class="gh-header-title-wrap">
            <span class="gh-section-tag"><?php esc_html_e( 'Academic Curriculum', 'growth-hub' ); ?></span>
            <h1 class="gh-page-title"><?php esc_html_e( 'My Enrolled Courses', 'growth-hub' ); ?></h1>
            <p class="gh-page-subtitle"><?php esc_html_e( 'Track your learning journey, resume active lessons, and view your cohort curriculum.', 'growth-hub' ); ?></p>
        </div>
        <div class="gh-header-stat-pills">
            <div class="gh-stat-pill">
                <span class="gh-pill-num"><?php echo esc_html( $total_enrolled ); ?></span>
                <span class="gh-pill-text"><?php esc_html_e( 'Total Tracks', 'growth-hub' ); ?></span>
            </div>
            <div class="gh-stat-pill">
                <span class="gh-pill-num" style="color: #10B981;"><?php echo esc_html( $in_progress_count ); ?></span>
                <span class="gh-pill-text"><?php esc_html_e( 'In Progress', 'growth-hub' ); ?></span>
            </div>
            <div class="gh-stat-pill">
                <span class="gh-pill-num" style="color: #632FD1;"><?php echo esc_html( $avg_progress ); ?>%</span>
                <span class="gh-pill-text"><?php esc_html_e( 'Avg Progress', 'growth-hub' ); ?></span>
            </div>
        </div>
    </div>

    <!-- Filter & Search Toolbar -->
    <div class="gh-courses-toolbar">
        <div class="gh-filter-tabs">
            <button type="button" class="gh-tab-btn active" data-filter="all" onclick="ghFilterCourses('all', this)">
                <?php esc_html_e( 'All Courses', 'growth-hub' ); ?> 
                <span class="gh-tab-count"><?php echo esc_html( $total_enrolled ); ?></span>
            </button>
            <button type="button" class="gh-tab-btn" data-filter="in-progress" onclick="ghFilterCourses('in-progress', this)">
                <?php esc_html_e( 'In Progress', 'growth-hub' ); ?> 
                <span class="gh-tab-count"><?php echo esc_html( $in_progress_count ); ?></span>
            </button>
            <button type="button" class="gh-tab-btn" data-filter="completed" onclick="ghFilterCourses('completed', this)">
                <?php esc_html_e( 'Completed', 'growth-hub' ); ?> 
                <span class="gh-tab-count"><?php echo esc_html( $completed_count ); ?></span>
            </button>
        </div>

        <div class="gh-courses-search-wrap">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#8C82B5" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="11" cy="11" r="8"></circle>
                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
            </svg>
            <input type="text" id="ghCourseSearch" class="gh-course-search-input" style="border: 0 !important; outline: 0 !important; background: transparent !important; box-shadow: none !important; padding: 0 !important; margin: 0 !important; border-radius: 0 !important;" placeholder="<?php esc_attr_e( 'Search by course title or mentor...', 'growth-hub' ); ?>" onkeyup="ghSearchCourses()" />
        </div>
    </div>

    <!-- Course Cards Grid -->
    <?php if ( empty( $courses_data ) ) : ?>
        <div class="gh-empty-courses-card">
            <div class="gh-empty-icon">
                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#632FD1" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path>
                    <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path>
                </svg>
            </div>
            <h3><?php esc_html_e( 'No enrolled courses found', 'growth-hub' ); ?></h3>
            <p><?php esc_html_e( 'You have not enrolled in any training tracks yet. Explore our open cohorts and start learning!', 'growth-hub' ); ?></p>
            <a href="<?php echo esc_url( home_url( '/courses/' ) ); ?>" class="gh-btn-browse">
                <?php esc_html_e( 'Explore Available Tracks', 'growth-hub' ); ?> &rarr;
            </a>
        </div>
    <?php else : ?>
        <div class="gh-student-courses-grid" id="ghStudentCoursesGrid">
            <?php foreach ( $courses_data as $course ) : ?>
                <div class="gh-student-course-card" data-status="<?php echo esc_attr( $course['status_key'] ); ?>" data-title="<?php echo esc_attr( strtolower( $course['title'] ) ); ?>" data-mentor="<?php echo esc_attr( strtolower( $course['mentor'] ) ); ?>">
                    <!-- Card Top Image / Banner -->
                    <div class="gh-course-banner">
                        <?php if ( ! empty( $course['thumb_url'] ) ) : ?>
                            <img src="<?php echo esc_url( $course['thumb_url'] ); ?>" alt="<?php echo esc_attr( $course['title'] ); ?>" class="gh-course-img" loading="lazy" onerror="this.style.display='none'; this.nextElementSibling.style.display='none'; this.nextElementSibling.nextElementSibling.style.display='block';" />
                            <div class="gh-course-img-overlay"></div>
                            <div class="gh-course-fallback-banner" style="display: none;">
                                <div class="gh-fallback-pattern"></div>
                            </div>
                        <?php else : ?>
                            <div class="gh-course-fallback-banner">
                                <div class="gh-fallback-pattern"></div>
                            </div>
                        <?php endif; ?>

                        <div class="gh-course-badge-overlay">
                            <span class="gh-cohort-pill"><?php echo esc_html( $course['cohort'] ); ?></span>
                            <?php if ( 'completed' === $course['status_key'] ) : ?>
                                <span class="gh-status-pill status-completed">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                    <?php echo esc_html( $course['status_label'] ); ?>
                                </span>
                            <?php else : ?>
                                <span class="gh-status-pill status-in-progress">
                                    <span class="gh-dot-live"></span>
                                    <?php echo esc_html( $course['status_label'] ); ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Card Body -->
                    <div class="gh-course-body">
                        <div class="gh-course-meta-top">
                            <span class="gh-mentor-tag">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                                <?php echo esc_html( $course['mentor'] ); ?>
                            </span>
                            <span class="gh-lessons-count-tag">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="5 3 19 12 5 21 5 3"></polygon></svg>
                                <?php printf( esc_html__( '%d Lessons', 'growth-hub' ), $course['total_lessons'] ); ?>
                            </span>
                        </div>

                        <h3 class="gh-course-card-title">
                            <a href="<?php echo esc_url( $course['url'] ); ?>" title="<?php echo esc_attr( $course['title'] ); ?>">
                                <?php echo esc_html( $course['title'] ); ?>
                            </a>
                        </h3>

                        <!-- Progress Bar Component -->
                        <div class="gh-card-progress-wrap">
                            <div class="gh-progress-info-row">
                                <span class="gh-lessons-done"><?php printf( esc_html__( '%d of %d lessons completed', 'growth-hub' ), $course['completed_lessons'], $course['total_lessons'] ); ?></span>
                                <span class="gh-progress-percentage"><?php echo esc_html( $course['percent'] ); ?>%</span>
                            </div>
                            <div class="gh-progress-track">
                                <div class="gh-progress-fill" style="width: <?php echo esc_attr( $course['percent'] ); ?>%;"></div>
                            </div>
                        </div>

                        <!-- Milestone / Next Step Box -->
                        <div class="gh-milestone-box">
                            <span class="gh-milestone-label"><?php esc_html_e( 'Current Milestone:', 'growth-hub' ); ?></span>
                            <span class="gh-milestone-text">
                                <?php if ( $course['percent'] >= 100 ) : ?>
                                    <?php esc_html_e( 'All curriculum modules completed! 🎉', 'growth-hub' ); ?>
                                <?php else : ?>
                                    <?php printf( esc_html__( 'Module %d &middot; Core Project Delivery', 'growth-hub' ), max( 1, (int) ceil( ( $course['completed_lessons'] + 1 ) / 4 ) ) ); ?>
                                <?php endif; ?>
                            </span>
                        </div>
                    </div>

                    <!-- Card Footer Actions -->
                    <div class="gh-course-footer">
                        <?php if ( $course['percent'] >= 100 ) : ?>
                            <a href="<?php echo esc_url( $course['url'] ); ?>" class="gh-btn-course-action action-completed">
                                <span><?php esc_html_e( 'Review Course', 'growth-hub' ); ?></span>
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg>
                            </a>
                        <?php elseif ( $course['percent'] > 0 ) : ?>
                            <a href="<?php echo esc_url( $course['continue_url'] ); ?>" class="gh-btn-course-action action-resume">
                                <span><?php esc_html_e( 'Resume Course', 'growth-hub' ); ?></span>
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg>
                            </a>
                        <?php else : ?>
                            <a href="<?php echo esc_url( $course['continue_url'] ); ?>" class="gh-btn-course-action action-start">
                                <span><?php esc_html_e( 'Start Learning', 'growth-hub' ); ?></span>
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg>
                            </a>
                        <?php endif; ?>

                        <a href="<?php echo esc_url( $course['url'] ); ?>" class="gh-btn-course-outline" title="<?php esc_attr_e( 'View Course Syllabus', 'growth-hub' ); ?>">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
                            <span><?php esc_html_e( 'Syllabus', 'growth-hub' ); ?></span>
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div id="ghNoResultsMessage" class="gh-empty-courses-card" style="display: none; margin-top: 20px;">
            <p style="font-size: 16px; color: #6B7280; margin: 0;"><?php esc_html_e( 'No courses match your search or filter criteria.', 'growth-hub' ); ?></p>
        </div>
    <?php endif; ?>
</div>

<script>
function ghFilterCourses(filter, btn) {
    document.querySelectorAll('.gh-tab-btn').forEach(function(b) {
        b.classList.remove('active');
    });
    btn.classList.add('active');

    var query = document.getElementById('ghCourseSearch').value.toLowerCase().trim();
    ghApplyFilters(filter, query);
}

function ghSearchCourses() {
    var activeTab = document.querySelector('.gh-tab-btn.active');
    var filter = activeTab ? activeTab.getAttribute('data-filter') : 'all';
    var query = document.getElementById('ghCourseSearch').value.toLowerCase().trim();
    ghApplyFilters(filter, query);
}

function ghApplyFilters(filter, query) {
    var cards = document.querySelectorAll('.gh-student-course-card');
    var visibleCount = 0;

    cards.forEach(function(card) {
        var status = card.getAttribute('data-status');
        var title = card.getAttribute('data-title') || '';
        var mentor = card.getAttribute('data-mentor') || '';

        var matchesStatus = (filter === 'all') || (status === filter);
        var matchesQuery = (query === '') || (title.indexOf(query) !== -1) || (mentor.indexOf(query) !== -1);

        if (matchesStatus && matchesQuery) {
            card.style.display = 'flex';
            visibleCount++;
        } else {
            card.style.display = 'none';
        }
    });

    var noRes = document.getElementById('ghNoResultsMessage');
    if (noRes) {
        noRes.style.display = (visibleCount === 0) ? 'block' : 'none';
    }
}
</script>

<style>
/* Student Courses Canvas */
.gh-student-courses-canvas {
    display: flex;
    flex-direction: column;
    gap: 24px;
    width: 100%;
}

/* Header Box */
.gh-student-header-box {
    background: #FFFFFF;
    border: 1px solid #EBE7F7;
    border-radius: 20px;
    padding: 28px 32px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 24px;
    box-shadow: 0 2px 12px rgba(27, 18, 64, 0.03);
    flex-wrap: wrap;
}

.gh-section-tag {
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

.gh-page-title {
    font-family: 'Poppins', sans-serif !important;
    font-size: 26px !important;
    font-weight: 700 !important;
    color: #1B1240 !important;
    margin: 0 0 6px 0 !important;
    line-height: 1.25 !important;
}

.gh-page-subtitle {
    font-size: 14px;
    color: #6B7280;
    margin: 0;
    line-height: 1.45;
}

.gh-header-stat-pills {
    display: flex;
    align-items: stretch;
    gap: 12px;
    flex-wrap: wrap;
}

.gh-stat-pill {
    background: #F8F7FC;
    border: 1px solid #EBE7F7;
    border-radius: 14px;
    padding: 12px 18px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    min-width: 95px;
}

.gh-pill-num {
    font-family: 'Poppins', sans-serif;
    font-size: 20px;
    font-weight: 700;
    color: #1B1240;
    line-height: 1.1;
    margin-bottom: 3px;
    text-align: center;
}

.gh-pill-text {
    font-size: 11px;
    font-weight: 700;
    color: #8C82B5;
    text-transform: uppercase;
    letter-spacing: 0.3px;
    text-align: center;
    white-space: nowrap;
    display: block;
    width: 100%;
}

/* Toolbar: Tabs & Search */
.gh-courses-toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 18px;
    flex-wrap: wrap;
}

.gh-filter-tabs {
    display: inline-flex;
    align-items: center;
    background: #EDEAF7;
    padding: 5px;
    border-radius: 14px;
    gap: 4px;
    max-width: 100%;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: none;
    -ms-overflow-style: none;
    flex-wrap: nowrap;
}

.gh-filter-tabs::-webkit-scrollbar {
    display: none;
}

.gh-tab-btn {
    border: none !important;
    background: transparent !important;
    padding: 8px 18px !important;
    border-radius: 10px !important;
    font-family: 'Poppins', sans-serif !important;
    font-size: 13.5px !important;
    font-weight: 600 !important;
    color: #4A4660 !important;
    cursor: pointer !important;
    transition: all 0.2s ease !important;
    display: inline-flex !important;
    align-items: center !important;
    gap: 8px !important;
    white-space: nowrap !important;
    flex-shrink: 0 !important;
    box-shadow: none !important;
    outline: none !important;
}

.gh-tab-btn:hover {
    background: #EDE8F8 !important;
    color: #632FD1 !important;
    box-shadow: none !important;
}

.gh-tab-btn.active,
.gh-tab-btn.active:hover {
    background: #632FD1 !important;
    color: #FFFFFF !important;
    box-shadow: 0 3px 10px rgba(99, 47, 209, 0.25) !important;
}

.gh-tab-count {
    background: rgba(0, 0, 0, 0.08) !important;
    color: inherit !important;
    font-size: 11px !important;
    padding: 2px 7px !important;
    border-radius: 999px !important;
    font-weight: 700 !important;
    line-height: 1.2 !important;
    display: inline-block !important;
}

.gh-tab-btn:hover .gh-tab-count {
    background: #D8D2EE !important;
    color: #632FD1 !important;
}

.gh-tab-btn.active .gh-tab-count,
.gh-tab-btn.active:hover .gh-tab-count {
    background: rgba(255, 255, 255, 0.25) !important;
    color: #FFFFFF !important;
}

.gh-courses-search-wrap {
    display: flex;
    align-items: center;
    gap: 10px;
    background: #FFFFFF;
    border: 1.5px solid #D8D2EE;
    border-radius: 14px;
    padding: 0 16px;
    height: 46px;
    min-width: 280px;
    flex-grow: 1;
    max-width: 380px;
    transition: border-color 0.2s ease, box-shadow 0.2s ease;
    overflow: hidden;
}

.gh-courses-search-wrap:focus-within {
    border-color: #632FD1;
    box-shadow: 0 0 0 3px rgba(99, 47, 209, 0.12);
}

.gh-portal-wrapper .gh-courses-search-wrap input,
.gh-portal-wrapper .gh-courses-search-wrap input[type="text"],
.gh-portal-wrapper .gh-courses-search-wrap input[type="search"],
.gh-course-search-input {
    border: 0 !important;
    border-style: none !important;
    outline: 0 !important;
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
    width: 100% !important;
    font-size: 13.5px !important;
    color: #1B1240 !important;
}

.gh-portal-wrapper .gh-courses-search-wrap input:focus,
.gh-course-search-input:focus {
    border: 0 !important;
    outline: 0 !important;
    box-shadow: none !important;
    background: transparent !important;
}

/* Courses Grid */
.gh-student-courses-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(360px, 1fr));
    gap: 24px;
}

.gh-student-course-card {
    background: #FFFFFF;
    border: 1px solid #EBE7F7;
    border-radius: 20px;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    box-shadow: 0 2px 14px rgba(27, 18, 64, 0.03);
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}

.gh-student-course-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 24px rgba(27, 18, 64, 0.07);
    border-color: #D8D2EE;
}

/* Card Banner & Image Handling */
.gh-course-banner {
    height: 180px;
    width: 100%;
    position: relative;
    overflow: hidden;
    padding: 16px;
    display: flex;
    align-items: flex-start;
    background-color: #1B1240;
}

.gh-course-img {
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
    z-index: 1;
    transition: transform 0.3s ease;
}

.gh-student-course-card:hover .gh-course-img {
    transform: scale(1.05);
}

.gh-course-img-overlay {
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: linear-gradient(180deg, rgba(27, 18, 64, 0.35) 0%, rgba(27, 18, 64, 0.75) 100%);
    z-index: 2;
}

.gh-course-fallback-banner {
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: linear-gradient(135deg, #1B1240 0%, #311B68 100%);
    z-index: 1;
}

.gh-fallback-pattern {
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background-image: radial-gradient(rgba(255, 255, 255, 0.12) 1.2px, transparent 1.2px);
    background-size: 14px 14px;
    opacity: 0.6;
}

.gh-course-badge-overlay {
    position: relative;
    z-index: 3;
    display: flex;
    justify-content: space-between;
    align-items: center;
    width: 100%;
    gap: 10px;
}

.gh-cohort-pill {
    background: rgba(27, 18, 64, 0.7);
    backdrop-filter: blur(8px);
    color: #FFFFFF;
    font-size: 11px;
    font-weight: 700;
    padding: 4px 10px;
    border-radius: 999px;
    letter-spacing: 0.3px;
    text-transform: uppercase;
}

.gh-status-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 11px;
    border-radius: 999px;
    font-size: 11.5px;
    font-weight: 700;
    white-space: nowrap;
}

.gh-status-pill.status-in-progress {
    background: rgba(16, 185, 129, 0.9);
    color: #FFFFFF;
}

.gh-status-pill.status-completed {
    background: rgba(79, 70, 229, 0.9);
    color: #FFFFFF;
}

.gh-dot-live {
    width: 6.5px;
    height: 6.5px;
    border-radius: 50%;
    background: #FFFFFF;
    display: inline-block;
}

/* Card Body */
.gh-course-body {
    padding: 22px 24px 16px;
    display: flex;
    flex-direction: column;
    flex-grow: 1;
}

.gh-course-meta-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 12.5px;
    color: #8C82B5;
    margin-bottom: 10px;
}

.gh-mentor-tag, .gh-lessons-count-tag {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-weight: 600;
}

.gh-course-card-title {
    font-family: 'Poppins', sans-serif !important;
    font-size: 18px !important;
    font-weight: 700 !important;
    line-height: 1.35 !important;
    margin: 0 0 16px 0 !important;
}

.gh-course-card-title a {
    color: #1B1240 !important;
    text-decoration: none !important;
    transition: color 0.15s ease;
}

.gh-course-card-title a:hover {
    color: #632FD1 !important;
}

/* Progress bar inside card */
.gh-card-progress-wrap {
    margin-bottom: 16px;
}

.gh-progress-info-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 12.5px;
    margin-bottom: 7px;
}

.gh-lessons-done {
    color: #6B7280;
    font-weight: 500;
}

.gh-progress-percentage {
    font-weight: 700;
    color: #10B981;
}

.gh-progress-track {
    width: 100%;
    height: 7px;
    background: #EDEAF7;
    border-radius: 999px;
    overflow: hidden;
}

.gh-progress-fill {
    height: 100%;
    background: linear-gradient(90deg, #10B981 0%, #34D399 100%);
    border-radius: 999px;
    transition: width 0.4s ease;
}

/* Milestone box */
.gh-milestone-box {
    background: #F8F7FC;
    border-left: 3px solid #632FD1;
    border-radius: 0 10px 10px 0;
    padding: 10px 14px;
    margin-top: auto;
    margin-bottom: 8px;
}

.gh-milestone-label {
    display: block;
    font-size: 11px;
    font-weight: 700;
    color: #8C82B5;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    margin-bottom: 2px;
}

.gh-milestone-text {
    font-size: 12.5px;
    font-weight: 600;
    color: #1B1240;
    line-height: 1.35;
}

/* Footer Actions */
.gh-course-footer {
    padding: 16px 24px 22px;
    display: flex;
    align-items: center;
    gap: 12px;
    border-top: 1px solid #F1EDFA;
}

.gh-btn-course-action {
    flex: 1;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 11px 18px;
    border-radius: 12px;
    font-family: 'Poppins', sans-serif;
    font-size: 13.5px;
    font-weight: 600;
    text-decoration: none !important;
    transition: all 0.2s ease;
}

.gh-btn-course-action.action-resume,
.gh-btn-course-action.action-start {
    background: #632FD1;
    color: #FFFFFF !important;
    box-shadow: 0 4px 14px rgba(99, 47, 209, 0.25);
}

.gh-btn-course-action.action-resume:hover,
.gh-btn-course-action.action-start:hover {
    background: #5224B8;
    transform: translateY(-1px);
    box-shadow: 0 6px 18px rgba(99, 47, 209, 0.35);
}

.gh-btn-course-action.action-completed {
    background: #F4F1FB;
    color: #632FD1 !important;
    border: 1px solid #D8D2EE;
}

.gh-btn-course-action.action-completed:hover {
    background: #EDE8F8;
    color: #5224B8 !important;
}

.gh-btn-course-outline {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 11px 14px;
    border-radius: 12px;
    background: #FFFFFF;
    border: 1.5px solid #E5E1F2;
    color: #4A4660 !important;
    font-family: 'Poppins', sans-serif;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none !important;
    transition: all 0.2s ease;
}

.gh-btn-course-outline:hover {
    border-color: #632FD1;
    color: #632FD1 !important;
    background: #FAF9FE;
}

/* Empty State */
.gh-empty-courses-card {
    background: #FFFFFF;
    border: 1px dashed #D8D2EE;
    border-radius: 20px;
    padding: 48px 30px;
    text-align: center;
    max-width: 540px;
    margin: 30px auto;
}

.gh-empty-icon {
    width: 80px;
    height: 80px;
    background: #F4F1FB;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 20px;
}

.gh-empty-courses-card h3 {
    font-family: 'Poppins', sans-serif;
    font-size: 20px;
    font-weight: 700;
    color: #1B1240;
    margin: 0 0 8px;
}

.gh-empty-courses-card p {
    font-size: 14px;
    color: #6B7280;
    margin: 0 0 24px;
    line-height: 1.5;
}

.gh-btn-browse {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: #632FD1;
    color: #FFFFFF !important;
    padding: 12px 24px;
    border-radius: 12px;
    font-family: 'Poppins', sans-serif;
    font-size: 14px;
    font-weight: 600;
    text-decoration: none !important;
    transition: all 0.2s ease;
}

.gh-btn-browse:hover {
    background: #5224B8;
}

/* Responsive Media Queries */
@media (max-width: 1024px) {
    .gh-student-courses-grid {
        grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
    }
}

@media (max-width: 768px) {
    .gh-student-header-box {
        padding: 20px 18px;
        flex-direction: column;
        align-items: flex-start;
        gap: 16px;
    }
    .gh-header-title-wrap {
        flex: 0 1 auto;
        width: 100%;
        margin-bottom: 2px;
    }
    .gh-header-stat-pills {
        width: 100%;
        display: flex;
        align-items: stretch;
        justify-content: space-between;
        gap: 6px;
    }
    .gh-stat-pill {
        flex: 1 1 0;
        min-width: 0;
        padding: 10px 4px;
        justify-content: center;
        align-items: center;
        text-align: center;
    }
    .gh-pill-num {
        font-size: 18px;
        margin-bottom: 3px;
        text-align: center;
    }
    .gh-pill-text {
        font-size: 9px;
        letter-spacing: 0.1px;
        white-space: nowrap;
        text-align: center;
        overflow: hidden;
        text-overflow: ellipsis;
        line-height: 1.2;
        display: block;
        width: 100%;
    }
    .gh-courses-toolbar {
        flex-direction: column;
        align-items: stretch;
        gap: 12px;
    }
    .gh-filter-tabs {
        width: 100% !important;
        display: flex !important;
        flex-wrap: nowrap !important;
        overflow-x: auto !important;
        -webkit-overflow-scrolling: touch !important;
        scrollbar-width: none !important;
        -ms-overflow-style: none !important;
        justify-content: flex-start !important;
        box-sizing: border-box !important;
        padding: 5px !important;
    }
    .gh-filter-tabs::-webkit-scrollbar {
        display: none !important;
    }
    .gh-tab-btn {
        flex: 0 0 auto !important;
        white-space: nowrap !important;
        padding: 8px 14px !important;
        font-size: 12.5px !important;
    }
    .gh-courses-search-wrap {
        max-width: 100%;
        min-width: 0;
        width: 100%;
    }
    .gh-student-courses-grid {
        grid-template-columns: 1fr;
        gap: 16px;
    }
    .gh-course-body {
        padding: 18px 18px 14px;
    }
    .gh-course-footer {
        padding: 14px 18px 18px;
    }
}
</style>

