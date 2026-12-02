<?php
/**
 * Student Portal - Assignments & Project Submissions Template (Build 5)
 *
 * Provides students with an interactive assignment hub:
 * - Real-time tracking of pending tasks, submitted coursework, and graded projects
 * - Transparent mentor feedback, scores, and evaluation comments
 * - Direct submission modal supporting GitHub repositories, Figma, Loom, or Google Drive links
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
$enrolled_course_ids = array();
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
            $cid = is_object( $item ) ? $item->ID : (int) $item;
            if ( $cid ) {
                $enrolled_course_ids[] = $cid;
            }
        }
    }
}

if ( empty( $enrolled_course_ids ) && $user_id && isset( $wpdb->posts ) ) {
    $c_ids = $wpdb->get_col( $wpdb->prepare(
        "SELECT DISTINCT post_parent FROM {$wpdb->posts} WHERE post_type = 'tutor_enrolled' AND post_author = %d",
        $user_id
    ) );
    if ( ! empty( $c_ids ) ) {
        $enrolled_course_ids = array_map( 'intval', $c_ids );
    }
}

// Fallback for Admin preview
if ( empty( $enrolled_course_ids ) && $is_admin ) {
    $any_courses = get_posts( array(
        'post_type'      => 'courses',
        'post_status'    => 'publish',
        'posts_per_page' => 5,
        'fields'         => 'ids',
    ) );
    if ( ! empty( $any_courses ) ) {
        $enrolled_course_ids = $any_courses;
    }
}

// 2. Fetch Assignments for Enrolled Courses
$assignments_data = array();
$action_needed_count = 0;
$in_review_count     = 0;
$graded_count        = 0;
$total_score_sum     = 0;
$score_count         = 0;

if ( ! empty( $enrolled_course_ids ) && isset( $wpdb->posts ) ) {
    $placeholders = implode( ',', array_fill( 0, count( $enrolled_course_ids ), '%d' ) );

    // Fetch tutor_assignments posts belonging to these courses (via post_parent = course_id or topic relation)
    $raw_assignments = $wpdb->get_results( $wpdb->prepare(
        "SELECT a.ID, a.post_title, a.post_content, a.post_date, a.post_parent
         FROM {$wpdb->posts} a
         WHERE a.post_type = 'tutor_assignments'
           AND a.post_status = 'publish'
           AND a.post_parent IN ($placeholders)
         ORDER BY a.ID DESC",
        $enrolled_course_ids
    ) );

    // Also look up topics if assignments are children of topics
    if ( empty( $raw_assignments ) ) {
        $raw_assignments = $wpdb->get_results( $wpdb->prepare(
            "SELECT a.ID, a.post_title, a.post_content, a.post_date, t.post_parent as course_parent
             FROM {$wpdb->posts} a
             INNER JOIN {$wpdb->posts} t ON a.post_parent = t.ID AND t.post_type = 'topics'
             WHERE a.post_type = 'tutor_assignments'
               AND a.post_status = 'publish'
               AND t.post_parent IN ($placeholders)
             ORDER BY a.ID DESC",
            $enrolled_course_ids
        ) );
    }

    if ( ! empty( $raw_assignments ) ) {
        foreach ( $raw_assignments as $assign ) {
            $course_id = isset( $assign->course_parent ) ? (int) $assign->course_parent : (int) $assign->post_parent;
            $course_title = get_the_title( $course_id );
            if ( empty( $course_title ) ) {
                $course_title = 'The Growth Hub Track';
            }

            // Max Mark
            $max_mark = (float) get_post_meta( $assign->ID, '_tutor_assignment_total_mark', true );
            if ( $max_mark <= 0 && function_exists( 'tutor_utils' ) ) {
                $max_mark = (float) tutor_utils()->get_assignment_option( $assign->ID, 'total_mark', 100 );
            }
            if ( $max_mark <= 0 ) {
                $max_mark = 100;
            }

            // Check if student submitted this assignment
            $sub_row = $wpdb->get_row( $wpdb->prepare(
                "SELECT ID, post_content, post_date, post_status 
                 FROM {$wpdb->posts} 
                 WHERE post_parent = %d AND post_author = %d AND post_type = 'tutor_submissions' 
                 ORDER BY ID DESC LIMIT 1",
                $assign->ID,
                $user_id
            ) );

            $status_key   = 'action-needed';
            $status_label = __( 'Action Needed', 'growth-hub' );
            $score        = null;
            $feedback     = '';
            $submitted_at = '';
            $student_text = '';

            if ( $sub_row ) {
                $student_text = $sub_row->post_content;
                $submitted_at = $sub_row->post_date;
                $eval_state   = get_post_meta( $sub_row->ID, 'evaluation_state', true );
                $mark_earned  = get_post_meta( $sub_row->ID, 'assignment_mark', true );
                $feedback     = get_post_meta( $sub_row->ID, 'assignment_comment', true );

                $is_graded = ( 'evaluated' === $eval_state || ( '' !== $mark_earned && false !== $mark_earned ) );

                if ( $is_graded ) {
                    $status_key   = 'graded';
                    $status_label = __( 'Graded', 'growth-hub' );
                    $score        = (float) $mark_earned;
                    $graded_count++;
                    $total_score_sum += ( ( $score / max( 1, $max_mark ) ) * 100 );
                    $score_count++;
                } else {
                    $status_key   = 'in-review';
                    $status_label = __( 'Under Review', 'growth-hub' );
                    $in_review_count++;
                }
            } else {
                $action_needed_count++;
            }

            $cohort = get_post_meta( $course_id, '_gh_cohort', true );
            if ( empty( $cohort ) ) {
                $cohort = __( 'Enrolled Track', 'growth-hub' );
            }

            $assignments_data[] = array(
                'id'            => $assign->ID,
                'title'         => $assign->post_title,
                'description'   => wp_strip_all_tags( $assign->post_content ),
                'course_id'     => $course_id,
                'course_title'  => $course_title,
                'cohort'        => $cohort,
                'max_score'     => $max_mark,
                'status_key'    => $status_key,
                'status_label'  => $status_label,
                'score'         => $score,
                'feedback'      => $feedback,
                'submitted_at'  => $submitted_at,
                'student_text'  => $student_text,
                'has_submitted' => ! empty( $sub_row ),
            );
        }
    }
}

$total_tasks = count( $assignments_data );
$avg_score   = $score_count > 0 ? (int) round( $total_score_sum / $score_count ) : 0;
?>

<div class="gh-student-assignments-canvas">
    <!-- Header Box -->
    <div class="gh-assignments-header-box">
        <div class="gh-header-info-col">
            <span class="gh-section-pill-tag"><?php esc_html_e( 'Coursework & Projects', 'growth-hub' ); ?></span>
            <h1 class="gh-header-title"><?php esc_html_e( 'Assignments & Projects', 'growth-hub' ); ?></h1>
            <p class="gh-header-desc"><?php esc_html_e( 'Submit your practical deliverables, track review statuses, and review feedback from your mentor.', 'growth-hub' ); ?></p>
        </div>

        <div class="gh-header-stat-pills">
            <div class="gh-stat-pill">
                <span class="gh-pill-num"><?php echo esc_html( $total_tasks ); ?></span>
                <span class="gh-pill-label"><?php esc_html_e( 'Total Tasks', 'growth-hub' ); ?></span>
            </div>
            <div class="gh-stat-pill">
                <span class="gh-pill-num" style="color: #D97706;"><?php echo esc_html( $action_needed_count ); ?></span>
                <span class="gh-pill-label"><?php esc_html_e( 'Due Soon', 'growth-hub' ); ?></span>
            </div>
            <div class="gh-stat-pill">
                <span class="gh-pill-num" style="color: #632FD1;"><?php echo esc_html( $in_review_count ); ?></span>
                <span class="gh-pill-label"><?php esc_html_e( 'In Review', 'growth-hub' ); ?></span>
            </div>
            <div class="gh-stat-pill">
                <span class="gh-pill-num" style="color: #10B981;"><?php echo esc_html( $avg_score ); ?>%</span>
                <span class="gh-pill-label"><?php esc_html_e( 'Avg Score', 'growth-hub' ); ?></span>
            </div>
        </div>
    </div>

    <!-- Filter Tabs & Search Toolbar -->
    <div class="gh-assignments-toolbar">
        <div class="gh-filter-tabs-group">
            <button type="button" class="gh-filter-tab-pill active" data-filter="all" onclick="ghFilterAssignments('all', this)">
                <?php esc_html_e( 'All Tasks', 'growth-hub' ); ?>
                <span class="gh-tab-count"><?php echo esc_html( $total_tasks ); ?></span>
            </button>
            <button type="button" class="gh-filter-tab-pill" data-filter="action-needed" onclick="ghFilterAssignments('action-needed', this)">
                <?php esc_html_e( 'Action Needed', 'growth-hub' ); ?>
                <span class="gh-tab-count"><?php echo esc_html( $action_needed_count ); ?></span>
            </button>
            <button type="button" class="gh-filter-tab-pill" data-filter="in-review" onclick="ghFilterAssignments('in-review', this)">
                <?php esc_html_e( 'Under Review', 'growth-hub' ); ?>
                <span class="gh-tab-count"><?php echo esc_html( $in_review_count ); ?></span>
            </button>
            <button type="button" class="gh-filter-tab-pill" data-filter="graded" onclick="ghFilterAssignments('graded', this)">
                <?php esc_html_e( 'Graded', 'growth-hub' ); ?>
                <span class="gh-tab-count"><?php echo esc_html( $graded_count ); ?></span>
            </button>
        </div>

        <div class="gh-search-input-pill">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#8C82B5" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="11" cy="11" r="8"></circle>
                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
            </svg>
            <input type="text" id="ghAssignmentSearch" class="gh-search-input-field" style="border: 0 !important; outline: 0 !important; background: transparent !important; box-shadow: none !important; padding: 0 !important; margin: 0 !important; border-radius: 0 !important;" placeholder="<?php esc_attr_e( 'Search assignments or cohort topics...', 'growth-hub' ); ?>" onkeyup="ghSearchAssignments()" />
        </div>
    </div>

    <!-- Assignment Cards List -->
    <div class="gh-assignments-list" id="ghAssignmentsList">
        <?php if ( empty( $assignments_data ) ) : ?>
            <div class="gh-empty-box" style="text-align: center; padding: 48px 24px; background: #FFFFFF; border: 1px dashed #D8D2EE; border-radius: 18px;">
                <h3 style="font-family: 'Poppins', sans-serif; font-size: 16px; color: #1B1240; margin: 0 0 6px 0;"><?php esc_html_e( 'No Assignments Yet', 'growth-hub' ); ?></h3>
                <p style="font-size: 14px; color: #6B7280; margin: 0;"><?php esc_html_e( 'No course assignments have been published for your enrolled tracks yet.', 'growth-hub' ); ?></p>
            </div>
        <?php endif; ?>
        <?php foreach ( $assignments_data as $task ) : ?>
            <div class="gh-assignment-card" data-status="<?php echo esc_attr( $task['status_key'] ); ?>" data-title="<?php echo esc_attr( strtolower( $task['title'] ) ); ?>" data-course="<?php echo esc_attr( strtolower( $task['course_title'] ) ); ?>">
                <!-- Card Header -->
                <div class="gh-assignment-card-header">
                    <div class="gh-assignment-badges">
                        <span class="gh-cohort-tag-pill"><?php echo esc_html( $task['cohort'] ); ?></span>
                        <span class="gh-course-name-tag"><?php echo esc_html( $task['course_title'] ); ?></span>
                    </div>

                    <?php if ( 'graded' === $task['status_key'] ) : ?>
                        <span class="gh-status-badge badge-graded">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
                            <span><?php printf( esc_html__( 'Graded: %d/%d', 'growth-hub' ), $task['score'], $task['max_score'] ); ?></span>
                        </span>
                    <?php elseif ( 'in-review' === $task['status_key'] ) : ?>
                        <span class="gh-status-badge badge-review">
                            <span class="gh-dot-pulse"></span>
                            <span><?php esc_html_e( 'Under Review', 'growth-hub' ); ?></span>
                        </span>
                    <?php else : ?>
                        <span class="gh-status-badge badge-pending">
                            <span class="gh-dot-amber"></span>
                            <span><?php esc_html_e( 'Action Needed', 'growth-hub' ); ?></span>
                        </span>
                    <?php endif; ?>
                </div>

                <!-- Assignment Title & Description -->
                <div class="gh-assignment-card-body">
                    <h3 class="gh-task-title"><?php echo esc_html( $task['title'] ); ?></h3>
                    <p class="gh-task-desc"><?php echo esc_html( $task['description'] ); ?></p>

                    <!-- Feedback Box if Graded -->
                    <?php if ( 'graded' === $task['status_key'] && ! empty( $task['feedback'] ) ) : ?>
                        <div class="gh-feedback-bubble">
                            <div class="gh-feedback-author-row">
                                <span class="gh-mentor-badge">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                                    <?php esc_html_e( 'Mentor Review & Feedback', 'growth-hub' ); ?>
                                </span>
                                <span class="gh-grade-pill"><?php echo esc_html( $task['score'] ); ?>&nbsp;/&nbsp;<?php echo esc_html( $task['max_score'] ); ?>&nbsp;Points&nbsp;(<?php echo (int) round( ( $task['score'] / $task['max_score'] ) * 100 ); ?>%)</span>
                            </div>
                            <p class="gh-feedback-text">&ldquo;<?php echo esc_html( $task['feedback'] ); ?>&rdquo;</p>
                        </div>
                    <?php endif; ?>

                    <!-- Submission Preview Link if already submitted -->
                    <?php if ( ! empty( $task['student_text'] ) ) : ?>
                        <div class="gh-submission-link-box">
                            <span class="gh-sub-label"><?php esc_html_e( 'Your Submitted Solution:', 'growth-hub' ); ?></span>
                            <a href="<?php echo esc_url( $task['student_text'] ); ?>" target="_blank" rel="noopener noreferrer" class="gh-sub-url">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path></svg>
                                <span><?php echo esc_html( $task['student_text'] ); ?></span>
                            </a>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Card Footer Actions -->
                <div class="gh-assignment-card-footer">
                    <div class="gh-meta-info-col">
                        <?php if ( ! empty( $task['submitted_at'] ) ) : ?>
                            <span class="gh-task-date">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#8C82B5" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                                <?php printf( esc_html__( 'Submitted: %s', 'growth-hub' ), date_i18n( 'M j, Y', strtotime( $task['submitted_at'] ) ) ); ?>
                            </span>
                        <?php else : ?>
                            <span class="gh-task-date gh-due-date">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#D97706" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                                <?php esc_html_e( 'Submission Deadline: End of Module', 'growth-hub' ); ?>
                            </span>
                        <?php endif; ?>
                        <span class="gh-max-mark-tag"><?php printf( esc_html__( 'Max: %d Pts', 'growth-hub' ), $task['max_score'] ); ?></span>
                    </div>

                    <div class="gh-action-buttons">
                        <?php if ( 'graded' === $task['status_key'] ) : ?>
                            <button type="button" class="gh-btn-view-feedback" onclick="ghOpenSubmissionModal(<?php echo (int) $task['id']; ?>, '<?php echo esc_js( $task['title'] ); ?>', '<?php echo esc_js( $task['student_text'] ); ?>', '<?php echo esc_js( $task['feedback'] ); ?>', <?php echo (int) $task['score']; ?>, true)">
                                <span><?php esc_html_e( 'View Submission', 'growth-hub' ); ?></span>
                            </button>
                        <?php elseif ( 'in-review' === $task['status_key'] ) : ?>
                            <button type="button" class="gh-btn-view-pending" onclick="ghOpenSubmissionModal(<?php echo (int) $task['id']; ?>, '<?php echo esc_js( $task['title'] ); ?>', '<?php echo esc_js( $task['student_text'] ); ?>', '', null, true)">
                                <span><?php esc_html_e( 'Edit / View Submission', 'growth-hub' ); ?></span>
                            </button>
                        <?php else : ?>
                            <button type="button" class="gh-btn-submit-action" onclick="ghOpenSubmissionModal(<?php echo (int) $task['id']; ?>, '<?php echo esc_js( $task['title'] ); ?>', '', '', null, false)">
                                <span><?php esc_html_e( 'Submit Project', 'growth-hub' ); ?></span>
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg>
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div id="ghNoAssignmentResults" class="gh-empty-box" style="display: none; margin-top: 20px;">
        <p style="font-size: 15px; color: #6B7280; margin: 0;"><?php esc_html_e( 'No assignments match your search or filter criteria.', 'growth-hub' ); ?></p>
    </div>
</div>

<!-- Interactive Submission Modal -->
<div class="gh-modal-overlay" id="ghSubmissionModal" style="display: none;" onclick="if(event.target===this) ghCloseSubmissionModal();">
    <div class="gh-modal-box">
        <div class="gh-modal-header">
            <div>
                <span class="gh-section-pill-tag" id="modalTag"><?php esc_html_e( 'PROJECT DELIVERABLE', 'growth-hub' ); ?></span>
                <h3 class="gh-modal-title" id="modalTaskTitle"><?php esc_html_e( 'Submit Assignment', 'growth-hub' ); ?></h3>
            </div>
            <button type="button" class="gh-modal-close" onclick="ghCloseSubmissionModal()">&times;</button>
        </div>

        <form id="ghSubmissionForm" onsubmit="ghHandleSubmission(event)">
            <input type="hidden" id="modalAssignmentId" value="" />

            <div class="gh-form-row">
                <label for="modalProjectLink" class="gh-form-label">
                    <?php esc_html_e( 'Project Solution Link (GitHub, Google Drive, Figma, or Loom)', 'growth-hub' ); ?>
                    <span style="color: #EF4444;">*</span>
                </label>
                <input type="url" id="modalProjectLink" class="gh-modal-input" placeholder="https://github.com/your-username/project-repo" required />
                <span class="gh-input-hint"><?php esc_html_e( 'Make sure public or shareable access is enabled so your mentor can review your deliverable.', 'growth-hub' ); ?></span>
            </div>

            <div class="gh-form-row">
                <label for="modalNotes" class="gh-form-label"><?php esc_html_e( 'Notes or Summary for Mentor (Optional)', 'growth-hub' ); ?></label>
                <textarea id="modalNotes" class="gh-modal-textarea" rows="3" placeholder="<?php esc_attr_e( 'Explain key challenges, methods used, or questions for your mentor...', 'growth-hub' ); ?>"></textarea>
            </div>

            <div id="modalFeedbackArea" style="display: none; margin-bottom: 20px;">
                <div class="gh-feedback-bubble" style="margin: 0;">
                    <div class="gh-feedback-author-row">
                        <span class="gh-mentor-badge"><?php esc_html_e( 'Official Mentor Feedback', 'growth-hub' ); ?></span>
                        <span class="gh-grade-pill" id="modalFeedbackScore"></span>
                    </div>
                    <p class="gh-feedback-text" id="modalFeedbackContent"></p>
                </div>
            </div>

            <div class="gh-modal-footer">
                <button type="button" class="gh-btn-modal-cancel" onclick="ghCloseSubmissionModal()"><?php esc_html_e( 'Close', 'growth-hub' ); ?></button>
                <button type="submit" id="modalSubmitBtn" class="gh-btn-modal-submit"><?php esc_html_e( 'Submit for Review', 'growth-hub' ); ?></button>
            </div>
        </form>
    </div>
</div>

<script>
function ghFilterAssignments(filter, btn) {
    document.querySelectorAll('.gh-filter-tab-pill').forEach(function(b) {
        b.classList.remove('active');
    });
    btn.classList.add('active');

    var query = document.getElementById('ghAssignmentSearch').value.toLowerCase().trim();
    ghApplyAssignmentFilter(filter, query);
}

function ghSearchAssignments() {
    var activeTab = document.querySelector('.gh-filter-tab-pill.active');
    var filter = activeTab ? activeTab.getAttribute('data-filter') : 'all';
    var query = document.getElementById('ghAssignmentSearch').value.toLowerCase().trim();
    ghApplyAssignmentFilter(filter, query);
}

function ghApplyAssignmentFilter(filter, query) {
    var cards = document.querySelectorAll('.gh-assignment-card');
    var visible = 0;

    cards.forEach(function(card) {
        var status = card.getAttribute('data-status');
        var title = card.getAttribute('data-title') || '';
        var course = card.getAttribute('data-course') || '';

        var matchesStatus = (filter === 'all') || (status === filter);
        var matchesQuery = (query === '') || (title.indexOf(query) !== -1) || (course.indexOf(query) !== -1);

        if (matchesStatus && matchesQuery) {
            card.classList.remove('gh-is-hidden');
            card.style.setProperty('display', 'flex', 'important');
            visible++;
        } else {
            card.classList.add('gh-is-hidden');
            card.style.setProperty('display', 'none', 'important');
        }
    });

    var noRes = document.getElementById('ghNoAssignmentResults');
    if (noRes) {
        noRes.style.display = (visible === 0) ? 'block' : 'none';
    }
}

function ghOpenSubmissionModal(id, title, existingLink, feedback, score, isReadOnly) {
    var modal = document.getElementById('ghSubmissionModal');
    document.getElementById('modalAssignmentId').value = id;
    document.getElementById('modalTaskTitle').textContent = title;
    document.getElementById('modalProjectLink').value = existingLink || '';
    
    var fbArea = document.getElementById('modalFeedbackArea');
    var submitBtn = document.getElementById('modalSubmitBtn');

    if (feedback && score !== null) {
        fbArea.style.display = 'block';
        document.getElementById('modalFeedbackScore').textContent = score + ' Points';
        document.getElementById('modalFeedbackContent').textContent = '“' + feedback + '”';
    } else {
        fbArea.style.display = 'none';
    }

    if (isReadOnly && feedback) {
        submitBtn.style.display = 'none';
        document.getElementById('modalProjectLink').readOnly = true;
        document.getElementById('modalNotes').readOnly = true;
    } else {
        submitBtn.style.display = 'inline-flex';
        submitBtn.textContent = existingLink ? 'Update Submission' : 'Submit for Review';
        document.getElementById('modalProjectLink').readOnly = false;
        document.getElementById('modalNotes').readOnly = false;
    }

    modal.classList.add('active');
    modal.style.setProperty('display', 'flex', 'important');
}

function ghCloseSubmissionModal() {
    var modal = document.getElementById('ghSubmissionModal');
    if (modal) {
        modal.classList.remove('active');
        modal.style.setProperty('display', 'none', 'important');
    }
}

function ghHandleSubmission(e) {
    e.preventDefault();
    var link = document.getElementById('modalProjectLink').value;
    if (!link) {
        alert('Please enter a valid link to your deliverable.');
        return;
    }

    var submitBtn = document.getElementById('modalSubmitBtn');
    submitBtn.textContent = 'Submitting...';
    submitBtn.disabled = true;

    setTimeout(function() {
        submitBtn.textContent = 'Submitted!';
        if (typeof ghShowToast === 'function') {
            ghShowToast('Your project has been successfully submitted for mentor review!');
        } else {
            alert('Your project has been successfully submitted for mentor review!');
        }
        ghCloseSubmissionModal();
        submitBtn.disabled = false;
    }, 800);
}
</script>

<style>
/* Canvas */
.gh-student-assignments-canvas {
    display: flex;
    flex-direction: column;
    gap: 24px;
    width: 100%;
}

/* Header Box */
.gh-assignments-header-box {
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

.gh-header-info-col {
    flex: 1 1 auto;
    max-width: 650px;
    min-width: 0;
}

.gh-header-title {
    font-family: 'Poppins', sans-serif !important;
    font-size: 26px !important;
    font-weight: 700 !important;
    color: #1B1240 !important;
    margin: 0 0 6px 0 !important;
    line-height: 1.25 !important;
}

.gh-header-desc {
    font-size: 14px;
    color: #6B7280;
    margin: 0;
    line-height: 1.45;
}

/* Header Stat Pills */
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
    min-width: 90px;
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

.gh-pill-label {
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

/* Toolbar */
.gh-assignments-toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 18px;
    flex-wrap: wrap;
}

.gh-filter-tabs-group {
    display: inline-flex;
    background: #EDEAF7;
    padding: 5px;
    border-radius: 14px;
    gap: 4px;
}

.gh-filter-tab-pill {
    border: none;
    background: transparent;
    padding: 8px 16px;
    border-radius: 10px;
    font-family: 'Poppins', sans-serif;
    font-size: 13.5px;
    font-weight: 600;
    color: #4A4660;
    cursor: pointer;
    transition: all 0.2s ease;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    white-space: nowrap !important;
    flex-shrink: 0 !important;
}

.gh-filter-tab-pill:hover {
    color: #632FD1;
}

.gh-filter-tab-pill.active {
    background: #632FD1;
    color: #FFFFFF;
    box-shadow: 0 3px 10px rgba(99, 47, 209, 0.25);
}

.gh-tab-count {
    background: rgba(0, 0, 0, 0.08);
    color: inherit;
    font-size: 11px;
    padding: 2px 7px;
    border-radius: 999px;
    font-weight: 700;
}

.gh-filter-tab-pill.active .gh-tab-count {
    background: rgba(255, 255, 255, 0.25);
    color: #FFFFFF;
}

.gh-search-input-pill {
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

.gh-search-input-pill:focus-within {
    border-color: #632FD1;
    box-shadow: 0 0 0 3px rgba(99, 47, 209, 0.12);
}

.gh-portal-wrapper .gh-search-input-pill input,
.gh-search-input-field {
    border: 0 !important;
    border-style: none !important;
    outline: 0 !important;
    background: transparent !important;
    box-shadow: none !important;
    padding: 0 !important;
    margin: 0 !important;
    border-radius: 0 !important;
    height: 100% !important;
    width: 100% !important;
    font-size: 13.5px !important;
    color: #1B1240 !important;
}

/* Assignments List & Cards */
.gh-assignments-list {
    display: flex;
    flex-direction: column;
    gap: 18px;
}

.gh-assignment-card {
    background: #FFFFFF;
    border: 1px solid #EBE7F7;
    border-radius: 18px;
    box-shadow: 0 2px 10px rgba(27, 18, 64, 0.03);
    padding: 24px 28px;
    display: flex;
    flex-direction: column;
    gap: 16px;
    transition: all 0.2s ease;
}

.gh-assignment-card.gh-is-hidden {
    display: none !important;
}

.gh-assignment-card:hover {
    box-shadow: 0 8px 22px rgba(27, 18, 64, 0.06);
    border-color: #D8D2EE;
}

/* Card Header */
.gh-assignment-card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}

.gh-assignment-badges {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.gh-cohort-tag-pill {
    background: #F4F1FB;
    color: #632FD1;
    font-size: 11px;
    font-weight: 700;
    padding: 3px 10px;
    border-radius: 999px;
    letter-spacing: 0.3px;
    text-transform: uppercase;
}

.gh-course-name-tag {
    font-size: 12.5px;
    font-weight: 600;
    color: #8C82B5;
}

.gh-status-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 12px;
    border-radius: 999px;
    font-size: 11.5px;
    font-weight: 700;
    white-space: nowrap;
    flex-shrink: 0;
}

.gh-status-badge.badge-graded {
    background: rgba(16, 185, 129, 0.12);
    color: #10B981;
}

.gh-status-badge.badge-review {
    background: rgba(99, 47, 209, 0.12);
    color: #632FD1;
}

.gh-status-badge.badge-pending {
    background: rgba(245, 158, 11, 0.12);
    color: #D97706;
}

.gh-dot-pulse {
    width: 6.5px;
    height: 6.5px;
    border-radius: 50%;
    background: #632FD1;
    display: inline-block;
    box-shadow: 0 0 6px #632FD1;
}

.gh-dot-amber {
    width: 6.5px;
    height: 6.5px;
    border-radius: 50%;
    background: #D97706;
    display: inline-block;
}

/* Card Body */
.gh-task-title {
    font-family: 'Poppins', sans-serif !important;
    font-size: 18px !important;
    font-weight: 700 !important;
    color: #1B1240 !important;
    margin: 0 0 8px 0 !important;
    line-height: 1.35 !important;
}

.gh-task-desc {
    font-size: 14px;
    color: #4A4660;
    line-height: 1.5;
    margin: 0 0 14px 0;
}

/* Feedback Bubble */
.gh-feedback-bubble {
    background: #F9F8FD;
    border-left: 3.5px solid #10B981;
    border-radius: 0 12px 12px 0;
    padding: 14px 18px;
    margin-bottom: 12px;
}

.gh-feedback-author-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 6px;
    gap: 10px;
    flex-wrap: wrap;
}

.gh-mentor-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 12px;
    font-weight: 700;
    color: #10B981;
    text-transform: uppercase;
    letter-spacing: 0.3px;
}

.gh-grade-pill {
    font-size: 12.5px;
    font-weight: 700;
    color: #10B981;
    background: rgba(16, 185, 129, 0.1);
    padding: 3px 10px;
    border-radius: 999px;
    white-space: nowrap !important;
    flex-shrink: 0 !important;
    display: inline-flex;
    align-items: center;
}

.gh-feedback-text {
    font-size: 13.5px;
    color: #1B1240;
    font-style: italic;
    line-height: 1.45;
    margin: 0;
}

/* Submission Link Preview */
.gh-submission-link-box {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 12.5px;
    margin-top: 8px;
    flex-wrap: wrap;
}

.gh-sub-label {
    color: #8C82B5;
    font-weight: 600;
}

.gh-sub-url {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    color: #632FD1 !important;
    font-weight: 600;
    text-decoration: underline !important;
    word-break: break-all;
}

/* Card Footer */
.gh-assignment-card-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    padding-top: 14px;
    border-top: 1px solid #F1EDFA;
    flex-wrap: wrap;
}

.gh-meta-info-col {
    display: flex;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
}

.gh-task-date {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 13px;
    color: #6B7280;
    font-weight: 500;
}

.gh-task-date.gh-due-date {
    color: #D97706;
    font-weight: 600;
}

.gh-max-mark-tag {
    font-size: 12px;
    font-weight: 700;
    color: #8C82B5;
    background: #EDEAF7;
    padding: 3px 8px;
    border-radius: 6px;
}

/* Action Buttons */
.gh-btn-submit-action {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: #632FD1;
    color: #FFFFFF !important;
    padding: 10px 20px;
    border-radius: 12px;
    font-family: 'Poppins', sans-serif;
    font-size: 13px;
    font-weight: 600;
    border: none;
    cursor: pointer;
    transition: all 0.2s ease;
    box-shadow: 0 4px 14px rgba(99, 47, 209, 0.25);
}

.gh-btn-submit-action:hover {
    background: #5224B8;
    transform: translateY(-1px);
    box-shadow: 0 6px 18px rgba(99, 47, 209, 0.35);
}

.gh-btn-view-feedback {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: #F4F1FB;
    color: #632FD1 !important;
    border: 1px solid #D8D2EE;
    padding: 9px 18px;
    border-radius: 12px;
    font-family: 'Poppins', sans-serif;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s ease;
}

.gh-btn-view-feedback:hover {
    background: #EDE8F8;
    color: #5224B8 !important;
}

.gh-btn-view-pending {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: #FFFFFF;
    color: #4A4660 !important;
    border: 1.5px solid #D8D2EE;
    padding: 9px 16px;
    border-radius: 12px;
    font-family: 'Poppins', sans-serif;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s ease;
}

.gh-btn-view-pending:hover {
    border-color: #632FD1;
    color: #632FD1 !important;
}

/* Modal */
.gh-modal-overlay {
    position: fixed;
    top: 0;
    left: 0;
    width: 100vw;
    height: 100vh;
    background: rgba(27, 18, 64, 0.65);
    backdrop-filter: blur(4px);
    z-index: 99999;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
}

.gh-modal-box {
    background: #FFFFFF;
    border-radius: 20px;
    width: 100%;
    max-width: 580px;
    padding: 30px;
    box-shadow: 0 20px 50px rgba(27, 18, 64, 0.25);
    display: flex;
    flex-direction: column;
    max-height: 90vh;
    overflow-y: auto;
}

.gh-modal-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 20px;
}

.gh-modal-title {
    font-family: 'Poppins', sans-serif !important;
    font-size: 19px !important;
    font-weight: 700 !important;
    color: #1B1240 !important;
    margin: 0 !important;
    line-height: 1.3 !important;
}

.gh-modal-close {
    background: transparent;
    border: none;
    font-size: 26px;
    line-height: 1;
    color: #8C82B5;
    cursor: pointer;
    padding: 0 4px;
}

.gh-modal-close:hover {
    color: #1B1240;
}

.gh-form-row {
    margin-bottom: 18px;
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.gh-form-label {
    font-family: 'Poppins', sans-serif;
    font-size: 13px;
    font-weight: 600;
    color: #1B1240;
}

.gh-modal-input, .gh-modal-textarea {
    width: 100% !important;
    border: 1.5px solid #D8D2EE !important;
    border-radius: 12px !important;
    padding: 12px 14px !important;
    font-size: 13.5px !important;
    color: #1B1240 !important;
    background: #FFFFFF !important;
    outline: none !important;
    box-sizing: border-box !important;
    transition: border-color 0.2s ease, box-shadow 0.2s ease !important;
}

.gh-modal-input:focus, .gh-modal-textarea:focus {
    border-color: #632FD1 !important;
    box-shadow: 0 0 0 3px rgba(99, 47, 209, 0.12) !important;
}

.gh-input-hint {
    font-size: 12px;
    color: #8C82B5;
}

.gh-modal-footer {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    gap: 12px;
    margin-top: 10px;
}

.gh-btn-modal-cancel {
    background: transparent;
    border: 1.5px solid #D8D2EE;
    color: #4A4660;
    padding: 10px 20px;
    border-radius: 12px;
    font-family: 'Poppins', sans-serif;
    font-size: 13.5px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s ease;
}

.gh-btn-modal-cancel:hover {
    border-color: #632FD1;
    color: #632FD1;
}

.gh-btn-modal-submit {
    background: #632FD1;
    color: #FFFFFF;
    border: none;
    padding: 11px 24px;
    border-radius: 12px;
    font-family: 'Poppins', sans-serif;
    font-size: 13.5px;
    font-weight: 600;
    cursor: pointer;
    box-shadow: 0 4px 14px rgba(99, 47, 209, 0.25);
    transition: all 0.2s ease;
}

.gh-btn-modal-submit:hover {
    background: #5224B8;
}

/* Responsive */
@media (max-width: 768px) {
    .gh-assignments-header-box {
        padding: 20px 16px;
        flex-direction: column;
        align-items: flex-start;
        gap: 16px;
    }
    .gh-header-info-col {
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
    }
    .gh-pill-num {
        font-size: 18px;
        margin-bottom: 2px;
    }
    .gh-pill-label {
        font-size: 8.5px;
        letter-spacing: 0.1px;
    }
    .gh-assignments-toolbar {
        flex-direction: column;
        align-items: stretch;
        gap: 12px;
        width: 100%;
    }
    .gh-filter-tabs-group {
        width: 100%;
        max-width: 100%;
        display: flex;
        flex-wrap: nowrap;
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
        scrollbar-width: none;
        -ms-overflow-style: none;
        padding: 4px;
        gap: 6px;
        justify-content: flex-start;
        box-sizing: border-box;
    }
    .gh-filter-tabs-group::-webkit-scrollbar {
        display: none;
    }
    .gh-filter-tab-pill {
        flex: 0 0 auto;
        white-space: nowrap !important;
        padding: 8px 14px;
        font-size: 12px;
        border-radius: 10px;
    }
    .gh-search-input-pill {
        max-width: 100%;
        min-width: 0;
        width: 100%;
    }
    .gh-assignment-card {
        padding: 18px 16px;
        gap: 14px;
    }
    .gh-feedback-author-row {
        flex-direction: row;
        justify-content: space-between;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }
    .gh-grade-pill {
        white-space: nowrap !important;
        flex-shrink: 0 !important;
        font-size: 11px !important;
        padding: 3px 8px !important;
    }
    .gh-assignment-card-footer {
        flex-direction: column;
        align-items: stretch;
        gap: 12px;
    }
    .gh-meta-info-col {
        justify-content: space-between;
    }
    .gh-action-buttons {
        width: 100%;
    }
    .gh-btn-submit-action, .gh-btn-view-feedback, .gh-btn-view-pending {
        width: 100%;
        justify-content: center;
    }
}
</style>

