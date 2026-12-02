<?php
/**
 * Tutor Dashboard - Class Log ("Log a class") Template
 * Direct match for Figma design
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$user_id = get_current_user_id();
$courses = GH_Portal_Class_Log::get_instructor_courses( $user_id );
$week_stats = GH_Portal_Class_Log::get_tutor_week_stats( $user_id );
$cancel_url = function_exists( 'gh_portal_dashboard_url' ) ? gh_portal_dashboard_url() : home_url( '/dashboard/' );
?>

<div class="gh-canvas-columns">
    <!-- Center Form Column -->
    <div>
        <div class="gh-header">
            <div>
                <h1><?php esc_html_e( 'Log a class', 'growth-hub' ); ?></h1>
                <p><?php esc_html_e( 'Takes about 30 seconds. Log each class within 24 hours of delivering it.', 'growth-hub' ); ?></p>
            </div>
            <a href="<?php echo esc_url( $cancel_url ); ?>" class="gh-btn-cancel"><?php esc_html_e( 'Cancel', 'growth-hub' ); ?></a>
        </div>

        <?php if ( isset( $_GET['gh_success'] ) ) : ?>
            <div class="gh-notice" style="background:#E8F5E9; color:#2E7D32;">
                <?php esc_html_e( 'Class log submitted successfully! Attendance check-in is now open for your learners.', 'growth-hub' ); ?>
            </div>
        <?php endif; ?>

        <?php if ( isset( $_GET['gh_error'] ) ) : ?>
            <div class="gh-notice" style="background:#ffebee; color:#c62828;">
                <?php echo esc_html( urldecode( $_GET['gh_error'] ) ); ?>
            </div>
        <?php endif; ?>

        <div class="gh-card gh-form-card">
            <h2 style="font-size:18px; margin-bottom:16px;"><?php esc_html_e( 'Class details', 'growth-hub' ); ?></h2>
            <div class="gh-notice">
                <?php esc_html_e( 'Prefilled from your scheduled live class. Change anything that differs from what happened.', 'growth-hub' ); ?>
            </div>

            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="gh_submit_class_log">
                <input type="hidden" name="status" value="publish">
                <?php wp_nonce_field( 'gh_save_class_log', 'gh_log_nonce' ); ?>
                <input type="hidden" name="mode" id="gh_f_mode" value="virtual">
                <input type="hidden" name="is_planned" id="gh_f_planned" value="1">

                <div class="gh-group">
                    <label class="gh-label"><?php esc_html_e( 'Course', 'growth-hub' ); ?></label>
                    <select name="course_id" class="gh-select">
                        <?php if ( ! empty( $courses ) ) : ?>
                            <?php foreach ( $courses as $c ) : ?>
                                <option value="<?php echo esc_attr( $c->ID ); ?>"><?php echo esc_html( $c->post_title ); ?></option>
                            <?php endforeach; ?>
                        <?php else : ?>
                            <option value="0"><?php esc_html_e( 'No courses available', 'growth-hub' ); ?></option>
                        <?php endif; ?>
                    </select>
                </div>

                <div class="gh-row-2">
                    <div class="gh-group">
                        <label class="gh-label"><?php esc_html_e( 'Cohort', 'growth-hub' ); ?></label>
                        <?php
                        $form_cohorts = array();
                        if ( ! empty( $courses ) ) {
                            foreach ( $courses as $c ) {
                                $c_coh = get_post_meta( $c->ID, '_gh_cohort', true );
                                if ( $c_coh && ! in_array( $c_coh, $form_cohorts, true ) ) {
                                    $form_cohorts[] = $c_coh;
                                }
                                $c_cohs = get_post_meta( $c->ID, '_gh_cohorts', true );
                                if ( is_array( $c_cohs ) ) {
                                    foreach ( $c_cohs as $cc ) {
                                        if ( $cc && ! in_array( $cc, $form_cohorts, true ) ) {
                                            $form_cohorts[] = $cc;
                                        }
                                    }
                                }
                            }
                        }
                        if ( empty( $form_cohorts ) ) {
                            $form_cohorts = array( __( 'Active Cohort', 'growth-hub' ) );
                        }
                        ?>
                        <select name="cohort" class="gh-select">
                            <?php foreach ( $form_cohorts as $f_coh ) : ?>
                                <option value="<?php echo esc_attr( $f_coh ); ?>"><?php echo esc_html( $f_coh ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="gh-group">
                        <label class="gh-label"><?php esc_html_e( 'Week', 'growth-hub' ); ?></label>
                        <select name="week_number" class="gh-select">
                            <?php for ( $w = 1; $w <= 12; $w++ ) : ?>
                                <option value="Week <?php echo $w; ?> of 12" <?php selected( $w, 1 ); ?>>Week <?php echo $w; ?> of 12</option>
                            <?php endfor; ?>
                        </select>
                    </div>
                </div>

                <div class="gh-row-2">
                    <div class="gh-group">
                        <label class="gh-label"><?php esc_html_e( 'Date', 'growth-hub' ); ?></label>
                        <input type="date" name="class_date" class="gh-input" value="<?php echo date( 'Y-m-d' ); ?>">
                    </div>
                    <div class="gh-group">
                        <label class="gh-label"><?php esc_html_e( 'Duration (Minutes)', 'growth-hub' ); ?></label>
                        <input type="number" name="duration" class="gh-input" value="90">
                    </div>
                </div>

                <div class="gh-group">
                    <label class="gh-label"><?php esc_html_e( 'Mode', 'growth-hub' ); ?></label>
                    <div class="gh-pills" id="gh-pills-mode">
                        <button type="button" class="gh-pill" data-val="physical"><?php esc_html_e( 'Physical', 'growth-hub' ); ?></button>
                        <button type="button" class="gh-pill active" data-val="virtual"><?php esc_html_e( 'Virtual', 'growth-hub' ); ?></button>
                    </div>
                </div>

                <div class="gh-group">
                    <label class="gh-label"><?php esc_html_e( 'Was this class planned?', 'growth-hub' ); ?></label>
                    <div class="gh-pills" id="gh-pills-planned">
                        <button type="button" class="gh-pill active" data-val="1"><?php esc_html_e( 'Planned in schedule', 'growth-hub' ); ?></button>
                        <button type="button" class="gh-pill" data-val="0"><?php esc_html_e( 'Extra class', 'growth-hub' ); ?></button>
                    </div>
                </div>

                <div class="gh-group">
                    <label class="gh-label"><?php esc_html_e( 'Topic Covered', 'growth-hub' ); ?></label>
                    <input type="text" name="topic" class="gh-input" placeholder="<?php esc_attr_e( 'e.g. Introduction to Responsive Layouts', 'growth-hub' ); ?>" required>
                </div>

                <div class="gh-group">
                    <label class="gh-label"><?php esc_html_e( 'Notes for the ops and bd manager (Optional)', 'growth-hub' ); ?></label>
                    <textarea name="notes" rows="4" class="gh-textarea" placeholder="<?php esc_attr_e( 'Two learners joined late because of data issues...', 'growth-hub' ); ?>"></textarea>
                </div>

                <div class="gh-actions">
                    <button type="submit" name="submit_action" value="publish" class="gh-btn-primary"><?php esc_html_e( 'Submit class log', 'growth-hub' ); ?></button>
                    <button type="submit" name="submit_action" value="draft" class="gh-btn-outline"><?php esc_html_e( 'Save draft', 'growth-hub' ); ?></button>
                </div>
            </form>
        </div>

        <?php
        // Fetch recent class logs for this tutor or course
        $recent_logs = get_posts( array(
            'post_type'      => 'gh_class_log',
            'post_status'    => array( 'publish' ),
            'author'         => $user_id,
            'posts_per_page' => 10,
            'orderby'        => 'date',
            'order'          => 'DESC',
        ) );
        if ( empty( $recent_logs ) && current_user_can( 'administrator' ) ) {
            $recent_logs = get_posts( array(
                'post_type'      => 'gh_class_log',
                'post_status'    => array( 'publish' ),
                'posts_per_page' => 10,
                'orderby'        => 'date',
                'order'          => 'DESC',
            ) );
        }
        ?>
        <div class="gh-card" style="margin-top:24px; padding:24px;">
            <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:14px; flex-wrap:wrap; gap:8px;">
                <div>
                    <h3 style="font-size:16px; margin:0 0 4px; font-weight:700; color:#1B1240; font-family:'Poppins',sans-serif;">
                        <?php esc_html_e( 'Recent Class Sessions & Live Attendance', 'growth-hub' ); ?>
                    </h3>
                    <p style="font-size:12px; color:#6B7280; margin:0;">
                        <?php esc_html_e( 'Real-time learner check-ins recorded from your QR codes and links.', 'growth-hub' ); ?>
                    </p>
                </div>
                <a href="<?php echo esc_url( function_exists( 'gh_portal_dashboard_url' ) ? gh_portal_dashboard_url( 'analytics' ) : home_url( '/dashboard/?tab=analytics' ) ); ?>" style="font-size:12.5px; font-weight:600; color:#632FD1; text-decoration:none;">
                    <?php esc_html_e( 'View Full Analytics &rarr;', 'growth-hub' ); ?>
                </a>
            </div>

            <?php if ( ! empty( $recent_logs ) ) : ?>
                <div style="overflow-x:auto;">
                    <table id="ghRecentClassLogTable" style="width:100%; border-collapse:collapse; font-size:13px; text-align:left;">
                        <thead>
                            <tr style="border-bottom:1.5px solid #ECE8F7; color:#6B7280; font-size:11px; text-transform:uppercase; letter-spacing:0.04em;">
                                <th style="padding:10px 8px;"><?php esc_html_e( 'Date & Week', 'growth-hub' ); ?></th>
                                <th style="padding:10px 8px;"><?php esc_html_e( 'Course & Topic', 'growth-hub' ); ?></th>
                                <th style="padding:10px 8px;"><?php esc_html_e( 'Mode', 'growth-hub' ); ?></th>
                                <th style="padding:10px 8px;"><?php esc_html_e( 'Checked In', 'growth-hub' ); ?></th>
                                <th style="padding:10px 8px; text-align:right;"><?php esc_html_e( 'Attendance Status', 'growth-hub' ); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( $recent_logs as $log ) :
                                $c_id = get_post_meta( $log->ID, '_gh_course_id', true );
                                $c_title = $c_id ? get_the_title( $c_id ) : __( 'Course', 'growth-hub' );
                                $week = get_post_meta( $log->ID, '_gh_week_number', true );
                                $date_val = get_post_meta( $log->ID, '_gh_class_date', true );
                                $date_disp = $date_val ? date_i18n( 'D j M', strtotime( $date_val ) ) : date_i18n( 'D j M', strtotime( $log->post_date ) );
                                $mode = get_post_meta( $log->ID, '_gh_mode', true );
                                $topic = get_post_meta( $log->ID, '_gh_topic', true );
                                if ( ! $topic ) $topic = $log->post_title;

                                $details = get_post_meta( $log->ID, '_gh_attendees_details', true );
                                $attendees = get_post_meta( $log->ID, '_gh_attendees', true );
                                $count = (int) get_post_meta( $log->ID, '_gh_attendance_count', true );

                                // Check fallback to course if log attendees are empty
                                if ( empty( $details ) && empty( $attendees ) && $c_id ) {
                                    $c_details = get_post_meta( $c_id, '_gh_attendees_details', true );
                                    $c_attendees = get_post_meta( $c_id, '_gh_attendees', true );
                                    $c_count = (int) get_post_meta( $c_id, '_gh_attendance_count', true );
                                    if ( ! empty( $c_details ) ) {
                                        $details = $c_details;
                                    }
                                    if ( ! empty( $c_attendees ) ) {
                                        $attendees = $c_attendees;
                                    }
                                    if ( ! $count && $c_count ) {
                                        $count = $c_count;
                                    }
                                }

                                $total_att = ! empty( $details ) ? count( $details ) : ( ! empty( $attendees ) ? count( $attendees ) : $count );
                                $log_status = get_post_meta( $log->ID, '_gh_checkin_status', true );
                                if ( ! $log_status && $c_id ) {
                                    $log_status = get_post_meta( $c_id, '_gh_checkin_status', true );
                                }
                                if ( ! $log_status ) {
                                    $log_status = 'open';
                                }
                                $is_closed = ( 'closed' === $log_status );
                            ?>
                                <tr class="gh-class-log-row" style="border-bottom:1px solid #F3F1FA;">
                                    <td style="padding:12px 8px; vertical-align:top;">
                                        <strong style="color:#1B1240;"><?php echo esc_html( $date_disp ); ?></strong>
                                        <div style="font-size:11px; color:#6B7280;"><?php echo esc_html( $week ? $week : 'Week 1' ); ?></div>
                                    </td>
                                    <td style="padding:12px 8px; vertical-align:top;">
                                        <div style="font-weight:600; color:#1B1240;"><?php echo esc_html( $topic ); ?></div>
                                        <div style="font-size:11.5px; color:#632FD1;"><?php echo esc_html( $c_title ); ?></div>
                                    </td>
                                    <td style="padding:12px 8px; vertical-align:top;">
                                        <span style="display:inline-block; padding:2px 8px; border-radius:10px; font-size:11px; font-weight:600; color:#fff; background:<?php echo 'virtual' === $mode ? '#10B981' : '#632FD1'; ?>;">
                                            <?php echo esc_html( ucfirst( $mode ? $mode : 'physical' ) ); ?>
                                        </span>
                                    </td>
                                    <td style="padding:12px 8px; vertical-align:top;">
                                        <div style="display:flex; align-items:center; gap:6px;">
                                            <span style="display:inline-block; width:8px; height:8px; border-radius:50%; background:<?php echo $total_att > 0 ? '#10B981' : '#D1D5DB'; ?>;"></span>
                                            <strong style="color:#1B1240;"><?php echo esc_html( $total_att ); ?></strong>
                                            <span style="font-size:12px; color:#6B7280;"><?php esc_html_e( 'checked in', 'growth-hub' ); ?></span>
                                        </div>
                                        <?php if ( ! empty( $details ) && is_array( $details ) ) : ?>
                                            <div style="font-size:11px; color:#4B5563; margin-top:4px; line-height:1.35;">
                                                <?php
                                                $names = array();
                                                foreach ( $details as $row ) {
                                                    $names[] = esc_html( $row['name'] );
                                                }
                                                echo implode( ', ', array_slice( $names, 0, 5 ) );
                                                if ( count( $names ) > 5 ) {
                                                    echo ' ' . sprintf( esc_html__( '+%d more', 'growth-hub' ), count( $names ) - 5 );
                                                }
                                                ?>
                                            </div>
                                        <?php elseif ( ! empty( $attendees ) && is_array( $attendees ) ) : ?>
                                            <div style="font-size:11px; color:#4B5563; margin-top:4px; line-height:1.35;">
                                                <?php
                                                $names = array();
                                                foreach ( $attendees as $att_id ) {
                                                    if ( is_numeric( $att_id ) ) {
                                                        $u = get_userdata( $att_id );
                                                        $names[] = $u ? esc_html( $u->display_name ) : 'Student #' . $att_id;
                                                    } else {
                                                        $names[] = esc_html( $att_id );
                                                    }
                                                }
                                                echo implode( ', ', array_slice( $names, 0, 5 ) );
                                                if ( count( $names ) > 5 ) {
                                                    echo ' ' . sprintf( esc_html__( '+%d more', 'growth-hub' ), count( $names ) - 5 );
                                                }
                                                ?>
                                            </div>
                                        <?php else : ?>
                                            <div style="font-size:11px; color:#9CA3AF; margin-top:4px;">
                                                <?php esc_html_e( 'Awaiting check-ins', 'growth-hub' ); ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td style="padding:12px 8px; vertical-align:top; text-align:right;">
                                        <div id="gh-att-status-<?php echo esc_attr( $log->ID ); ?>" style="margin-bottom:6px;">
                                            <?php if ( $is_closed ) : ?>
                                                <span style="display:inline-flex; align-items:center; gap:4px; padding:3px 8px; border-radius:12px; font-size:11px; font-weight:600; background:#FEE2E2; color:#DC2626;">🔒 <?php esc_html_e( 'Closed', 'growth-hub' ); ?></span>
                                            <?php else : ?>
                                                <span style="display:inline-flex; align-items:center; gap:4px; padding:3px 8px; border-radius:12px; font-size:11px; font-weight:600; background:#ECFDF5; color:#059669;">● <?php esc_html_e( 'Open', 'growth-hub' ); ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <button type="button" onclick="ghToggleAttendanceStatus(<?php echo (int) $log->ID; ?>, this)" style="padding:5px 12px; font-size:12px; border-radius:6px; font-weight:500; cursor:pointer; border:1px solid #D1D5DB; background:#FFFFFF; color:#374151; transition:all 0.15s ease;">
                                            <?php echo $is_closed ? esc_html__( 'Reopen', 'growth-hub' ) : esc_html__( 'Close Attendance', 'growth-hub' ); ?>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <!-- Responsive Pagination -->
                <div id="ghClassLogPagination" class="gh-pagination-wrap"></div>
            <?php else : ?>
                <div style="background:#F9FAFB; border-radius:12px; padding:20px; text-align:center; color:#6B7280; font-size:13px;">
                    <?php esc_html_e( 'No class sessions logged yet. Submit your first class log above to open attendance check-in for learners.', 'growth-hub' ); ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Right Column Rail -->
    <div>
        <div class="gh-card gh-rail-card">
            <h3 style="font-size:16px; margin-bottom:16px;"><?php esc_html_e( 'What happens after you submit', 'growth-hub' ); ?></h3>
            <ul class="gh-step-list">
                <li><span class="gh-num">1</span> <?php esc_html_e( 'Learners get a one-tap check-in and a two-question pulse for this class.', 'growth-hub' ); ?></li>
                <li><span class="gh-num">2</span> <?php esc_html_e( 'Attendance is counted from learner check-ins and Zoom reports, not from you.', 'growth-hub' ); ?></li>
                <li><span class="gh-num">3</span> <?php esc_html_e( 'Your class counts toward this week\'s delivered vs planned score.', 'growth-hub' ); ?></li>
                <li><span class="gh-num">4</span> <?php esc_html_e( 'The Ops and BD Manager sees it in the Cohort Delivery view.', 'growth-hub' ); ?></li>
            </ul>
        </div>

        <div class="gh-card gh-rail-card">
            <h3 style="font-size:16px; margin-bottom:16px;"><?php esc_html_e( 'Your week so far', 'growth-hub' ); ?></h3>
            <div class="gh-stat-line"><span><?php esc_html_e( 'Classes planned', 'growth-hub' ); ?></span> <strong><?php echo esc_html( $week_stats['planned'] ); ?></strong></div>
            <div class="gh-stat-line"><span><?php esc_html_e( 'Classes logged', 'growth-hub' ); ?></span> <strong><?php echo esc_html( $week_stats['logged'] ); ?></strong></div>
            <div class="gh-stat-line alert"><span><?php esc_html_e( 'Still to log', 'growth-hub' ); ?></span> <strong><?php echo esc_html( $week_stats['still'] ); ?></strong></div>
        </div>

        <div class="gh-card gh-rail-card" style="background: #FDFCFE; border: 1.5px solid #D8D2EE;">
            <h3 style="font-size:15px; margin-bottom:8px; color:#1B1240;"><?php esc_html_e( 'Live Hub Check-in', 'growth-hub' ); ?></h3>
            <p style="font-size:12px; color:#6B7280; line-height:1.4; margin-bottom:14px;">
                <?php esc_html_e( 'Delivering an in-person class? Project the QR code on your screen for learners to scan with their phones.', 'growth-hub' ); ?>
            </p>
            <button type="button" class="gh-btn-primary" style="width:100%; padding:10px 14px; font-size:13px; margin-bottom:8px;" onclick="ghOpenProjectorModal()">
                <?php esc_html_e( 'Project Class QR Code', 'growth-hub' ); ?>
            </button>
            <button type="button" class="gh-btn-outline" style="width:100%; padding:9px 14px; font-size:12.5px;" onclick="ghCopyCheckinLink()">
                <?php esc_html_e( 'Copy Check-in Link', 'growth-hub' ); ?>
            </button>
        </div>

        <div class="gh-saved-fields">
            <strong style="display:block; margin-bottom:4px;"><?php esc_html_e( 'Saved fields', 'growth-hub' ); ?></strong>
            <?php esc_html_e( 'Tutor, course, cohort, week number, date, mode, planned or extra, duration, topic, notes, logged at.', 'growth-hub' ); ?>
        </div>
    </div>
</div>

<!-- Projector Fullscreen QR Code Modal for In-Person Classes -->
<div id="gh-projector-modal" onclick="if(event.target===this) ghCloseProjectorModal();" style="display:none; position:fixed; top:0; left:0; right:0; bottom:0; background:rgba(27,18,64,0.85); z-index:999999; align-items:center; justify-content:center; padding:20px;">
    <div style="background:#FFFFFF; border-radius:24px; padding:32px 28px; max-width:440px; width:100%; text-align:center; box-shadow:0 20px 50px rgba(0,0,0,0.3); position:relative;">
        <button type="button" onclick="ghCloseProjectorModal()" style="position:absolute; top:16px; right:18px; background:transparent; border:none; font-size:26px; color:#6B7280; cursor:pointer;">&times;</button>
        
        <span style="background:#F4F1FB; color:#632FD1; font-family:'Poppins',sans-serif; font-size:11px; font-weight:700; padding:4px 12px; border-radius:9999px; text-transform:uppercase;">
            <?php esc_html_e( 'Classroom Check-in', 'growth-hub' ); ?>
        </span>
        
        <h2 style="font-size:20px; font-weight:700; color:#1B1240; margin:16px 0 6px; font-family:'Poppins',sans-serif;">
            <?php esc_html_e( 'Scan to Check in', 'growth-hub' ); ?>
        </h2>
        <p style="font-size:13px; color:#6B7280; margin:0 0 20px;">
            <?php esc_html_e( 'Open your phone camera or QR scanner and point it at the code below.', 'growth-hub' ); ?>
        </p>

        <div style="width:200px; height:200px; margin:0 auto 18px; border:2px solid #1B1240; border-radius:16px; display:flex; align-items:center; justify-content:center; padding:10px; background:#FFFFFF;">
            <img id="gh-proj-qr-img" src="" alt="Live QR Code" width="180" height="180" style="display:block;">
        </div>

        <p id="gh-proj-url-disp" style="font-size:11.5px; color:#632FD1; word-break:break-all; margin:0 0 20px; font-weight:600;"></p>

        <button type="button" class="gh-btn-primary" style="width:100%; padding:12px;" onclick="ghCloseProjectorModal()">
            <?php esc_html_e( 'Done / Close Screen', 'growth-hub' ); ?>
        </button>
    </div>
</div>

<script>
function ghGetLiveCheckinUrl() {
    var loggedClassId = <?php echo isset( $_GET['logged_class_id'] ) ? (int) $_GET['logged_class_id'] : 0; ?>;
    var courseSel = document.querySelector('select[name="course_id"]');
    var courseId = courseSel ? courseSel.value : '1';
    var classId = loggedClassId ? loggedClassId : courseId;
    var baseUrl = <?php echo json_encode( home_url( '/check-in/' ) ); ?>;
    return baseUrl + '?class_id=' + classId + '&step=physical';
}

function ghOpenProjectorModal() {
    var url = ghGetLiveCheckinUrl();
    var qrImg = document.getElementById('gh-proj-qr-img');
    var urlDisp = document.getElementById('gh-proj-url-disp');
    var modal = document.getElementById('gh-projector-modal');
    if (qrImg) {
        qrImg.src = 'https://api.qrserver.com/v1/create-qr-code/?size=200x200&margin=0&color=1B1240&data=' + encodeURIComponent(url);
    }
    if (urlDisp) {
        urlDisp.innerText = url;
    }
    if (modal) {
        modal.classList.add('active');
        modal.style.setProperty('display', 'flex', 'important');
    }
}

function ghCloseProjectorModal() {
    var modal = document.getElementById('gh-projector-modal');
    if (modal) {
        modal.classList.remove('active');
        modal.style.setProperty('display', 'none', 'important');
    }
}

function ghCopyCheckinLink() {
    var url = ghGetLiveCheckinUrl();
    if (navigator.clipboard) {
        navigator.clipboard.writeText(url).then(function() {
            if (typeof ghToast === 'function') {
                ghToast('Check-in link copied to clipboard!');
            }
        });
    } else {
        if (typeof ghToast === 'function') {
            ghToast('Check-in URL: ' + url, 'info');
        }
    }
}

function ghToggleAttendanceStatus(logId, btn) {
    if (!logId) return;
    var originalText = btn.innerText;
    btn.innerText = 'Updating...';
    btn.disabled = true;

    var ajaxUrl = <?php echo json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
    var nonce   = <?php echo json_encode( wp_create_nonce( 'gh_class_log_action' ) ); ?>;

    var formData = new FormData();
    formData.append('action', 'gh_toggle_class_attendance_status');
    formData.append('log_id', logId);
    formData.append('nonce', nonce);

    fetch(ajaxUrl, {
        method: 'POST',
        body: formData
    })
    .then(function(res) { return res.json(); })
    .then(function(data) {
        btn.disabled = false;
        if (data && data.success) {
            var newStatus = data.data.new_status;
            var badge = document.getElementById('gh-att-status-' + logId);
            if (badge) {
                if (newStatus === 'closed') {
                    badge.innerHTML = '<span style="display:inline-flex; align-items:center; gap:4px; padding:3px 8px; border-radius:12px; font-size:11px; font-weight:600; background:#FEE2E2; color:#DC2626;">🔒 Closed</span>';
                    btn.innerText = 'Reopen';
                } else {
                    badge.innerHTML = '<span style="display:inline-flex; align-items:center; gap:4px; padding:3px 8px; border-radius:12px; font-size:11px; font-weight:600; background:#ECFDF5; color:#059669;">● Open</span>';
                    btn.innerText = 'Close Attendance';
                }
            }
            if (typeof ghToast === 'function') {
                ghToast(data.data.message || 'Attendance status updated!', 'success');
            }
        } else {
            btn.innerText = originalText;
            var errMsg = (data && data.data && data.data.message) ? data.data.message : 'Error toggling attendance status.';
            if (typeof ghToast === 'function') {
                ghToast(errMsg, 'error');
            } else {
                alert(errMsg);
            }
        }
    })
    .catch(function(err) {
        btn.disabled = false;
        btn.innerText = originalText;
        if (typeof ghToast === 'function') {
            ghToast('Server error toggling attendance status.', 'error');
        } else {
            alert('Server error toggling attendance status.');
        }
    });
}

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
    ghInitTablePagination({
        tableId: 'ghRecentClassLogTable',
        rowSelector: '.gh-class-log-row',
        containerId: 'ghClassLogPagination',
        pageSize: 10
    });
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
</script>
