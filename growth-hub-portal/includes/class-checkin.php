<?php
/**
 * Learner Check-in & Weekly Pulse Handler (Build 4 of 8)
 * Handles physical QR check-ins, Zoom virtual confirmations, weekly pulse ratings, and absence reasons.
 *
 * Author: Adeleye Shina
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class GH_Portal_Checkin {

    public static function init() {
        // AJAX Endpoints
        add_action( 'wp_ajax_gh_learner_checkin', array( __CLASS__, 'handle_checkin' ) );
        add_action( 'wp_ajax_nopriv_gh_learner_checkin', array( __CLASS__, 'handle_checkin' ) );

        add_action( 'wp_ajax_gh_learner_pulse', array( __CLASS__, 'handle_pulse' ) );
        add_action( 'wp_ajax_nopriv_gh_learner_pulse', array( __CLASS__, 'handle_pulse' ) );

        add_action( 'wp_ajax_gh_learner_absence', array( __CLASS__, 'handle_absence' ) );
        add_action( 'wp_ajax_nopriv_gh_learner_absence', array( __CLASS__, 'handle_absence' ) );

        // Shortcode [growth_hub_checkin]
        add_shortcode( 'growth_hub_checkin', array( __CLASS__, 'render_shortcode' ) );
    }

    /**
     * Handle attendance check-in (Physical QR or Virtual Confirm)
     */
    public static function handle_checkin() {
        check_ajax_referer( 'gh_checkin_nonce', 'nonce' );

        $class_id = isset( $_POST['class_id'] ) ? absint( $_POST['class_id'] ) : 0;
        $user_id  = get_current_user_id();
        $mode     = isset( $_POST['mode'] ) && in_array( $_POST['mode'], array( 'physical', 'virtual' ), true ) ? $_POST['mode'] : 'physical';

        if ( ! $user_id ) {
            $identifier = isset( $_POST['learner_name'] ) ? sanitize_text_field( $_POST['learner_name'] ) : '';
            if ( ! empty( $identifier ) ) {
                // Try finding student by email or login
                $found_user = is_email( $identifier ) ? get_user_by( 'email', $identifier ) : get_user_by( 'login', $identifier );
                if ( $found_user ) {
                    $user_id = $found_user->ID;
                } else {
                    $guest_name = $identifier;
                }
            } else {
                wp_send_json_error( array( 'message' => __( 'Please enter your student email or name to confirm attendance.', 'growth-hub' ) ) );
            }
        }

        $course_id = 0;
        $actual_log_id = 0;
        if ( $class_id ) {
            $class_post = get_post( $class_id );
            if ( $class_post ) {
                if ( 'courses' === $class_post->post_type ) {
                    $course_id = $class_id;
                    $latest_log = get_posts( array(
                        'post_type'   => 'gh_class_log',
                        'meta_key'    => '_gh_course_id',
                        'meta_value'  => $course_id,
                        'numberposts' => 1,
                        'orderby'     => 'date',
                        'order'       => 'DESC',
                    ) );
                    if ( ! empty( $latest_log ) ) {
                        $actual_log_id = $latest_log[0]->ID;
                    }
                } elseif ( 'gh_class_log' === $class_post->post_type ) {
                    $actual_log_id = $class_id;
                    $course_id = absint( get_post_meta( $class_id, '_gh_course_id', true ) );
                }
            }
        }

        // Primary session reference for single-log enforcement
        $primary_session_id = $actual_log_id ? $actual_log_id : $class_id;

        // Check if student is enrolled in this course (Business Rule: Unenrolled students cannot check in)
        if ( $user_id && $course_id && ! current_user_can( 'administrator' ) ) {
            global $wpdb;
            $is_enrolled = false;

            if ( function_exists( 'tutor_utils' ) && method_exists( tutor_utils(), 'is_enrolled' ) ) {
                $is_enrolled = (bool) tutor_utils()->is_enrolled( $course_id, $user_id );
            }
            if ( ! $is_enrolled && isset( $wpdb->posts ) ) {
                $is_enrolled = (bool) $wpdb->get_var( $wpdb->prepare(
                    "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'tutor_enrolled' AND post_author = %d AND post_parent = %d AND post_status = 'completed' LIMIT 1",
                    $user_id,
                    $course_id
                ) );
            }
            if ( ! $is_enrolled && isset( $wpdb->prefix ) ) {
                $tutor_tbl = $wpdb->prefix . 'tutor_enrolments';
                if ( $wpdb->get_var( "SHOW TABLES LIKE '{$tutor_tbl}'" ) ) {
                    $is_enrolled = (bool) $wpdb->get_var( $wpdb->prepare(
                        "SELECT enrolment_id FROM {$tutor_tbl} WHERE user_id = %d AND course_id = %d AND status = 'completed' LIMIT 1",
                        $user_id,
                        $course_id
                    ) );
                }
            }
            if ( ! $is_enrolled ) {
                $fl_paid = (int) get_user_meta( $user_id, '_gh_fl_weeks_paid_' . $course_id, true );
                if ( $fl_paid > 0 || get_user_meta( $user_id, '_tutor_course_' . $course_id . '_enrolled', true ) || get_user_meta( $user_id, '_gh_fl_payment_log_' . $course_id, true ) ) {
                    $is_enrolled = true;
                }
            }

            if ( ! $is_enrolled ) {
                $c_name = get_the_title( $course_id );
                wp_send_json_error( array(
                    'message'      => sprintf( __( 'You cannot check into this class because you are not enrolled in "%s". Attendance is strictly restricted to students who have purchased or enrolled in this course.', 'growth-hub' ), $c_name ? $c_name : 'this course' ),
                    'not_enrolled' => true,
                ) );
            }
        }


        // Check if attendance for this session has been closed by the tutor
        if ( $primary_session_id ) {
            $session_status = get_post_meta( $primary_session_id, '_gh_checkin_status', true );
            if ( 'closed' === $session_status ) {
                wp_send_json_error( array(
                    'message' => __( 'Attendance check-in for this class session has been closed by the tutor. New submissions are no longer accepted.', 'growth-hub' ),
                    'closed'  => true,
                ) );
            }
        }

        // Prevent duplicate check-ins for the same class log session
        $already_checked_in = false;
        if ( $user_id && $primary_session_id ) {
            // A. Check fast user meta flag for this session
            if ( get_user_meta( $user_id, '_gh_checked_in_log_' . $primary_session_id, true ) ) {
                $already_checked_in = true;
            }

            // B. Check user attendance history
            if ( ! $already_checked_in && $course_id ) {
                $history = get_user_meta( $user_id, '_gh_attendance_history_' . $course_id, true );
                if ( is_array( $history ) ) {
                    foreach ( $history as $h_item ) {
                        if ( isset( $h_item['class_id'] ) && (int) $h_item['class_id'] === (int) $primary_session_id ) {
                            $already_checked_in = true;
                            break;
                        }
                    }
                }
            }
        }

        // C. Check class log attendee lists (by ID, login, or email)
        if ( ! $already_checked_in && $primary_session_id ) {
            $attendee_list = get_post_meta( $primary_session_id, '_gh_attendees', true );
            $identifier_to_check = $user_id ? $user_id : ( isset( $guest_name ) ? $guest_name : '' );
            if ( is_array( $attendee_list ) && ! empty( $identifier_to_check ) ) {
                if ( in_array( $identifier_to_check, $attendee_list, false ) || in_array( (string) $identifier_to_check, $attendee_list, true ) ) {
                    $already_checked_in = true;
                }
            }

            // Also check email in details
            $details = get_post_meta( $primary_session_id, '_gh_attendees_details', true );
            if ( ! $already_checked_in && is_array( $details ) ) {
                $my_email = $user_id ? ( get_userdata( $user_id ) ? get_userdata( $user_id )->user_email : '' ) : ( ( isset( $guest_name ) && is_email( $guest_name ) ) ? $guest_name : '' );
                if ( ! empty( $my_email ) ) {
                    foreach ( $details as $row ) {
                        if ( ! empty( $row['email'] ) && strtolower( trim( $row['email'] ) ) === strtolower( trim( $my_email ) ) ) {
                            $already_checked_in = true;
                            break;
                        }
                        if ( ! empty( $row['user_id'] ) && (int) $row['user_id'] === (int) $user_id && $user_id > 0 ) {
                            $already_checked_in = true;
                            break;
                        }
                    }
                }
            }
        }

        if ( $already_checked_in ) {
            // Stop duplicate counting: return success smoothly without double-incrementing
            wp_send_json_success( array(
                'message'        => __( 'You have already checked into this class session! Attendance is already recorded.', 'growth-hub' ),
                'already_logged' => true,
                'class_id'       => $class_id,
            ) );
        }

        // Mark user meta flag so subsequent checks are instant with the student's exact check-in timestamp
        if ( $user_id && $primary_session_id ) {
            update_user_meta( $user_id, '_gh_checked_in_log_' . $primary_session_id, current_time( 'mysql' ) );
        }

        if ( $user_id && $course_id ) {
            // 1. Increment learner attendance count for this course
            $current_count = (int) get_user_meta( $user_id, '_gh_attendance_count_' . $course_id, true );
            update_user_meta( $user_id, '_gh_attendance_count_' . $course_id, $current_count + 1 );

            // 2. Save log into learner attendance history
            $history = get_user_meta( $user_id, '_gh_attendance_history_' . $course_id, true );
            if ( ! is_array( $history ) ) {
                $history = array();
            }
            $history[] = array(
                'class_id'  => $primary_session_id,
                'mode'      => $mode,
                'timestamp' => current_time( 'mysql' ),
                'device'    => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
            );
            update_user_meta( $user_id, '_gh_attendance_history_' . $course_id, $history );
        }

        // 3. Increment class log total attendee count & save detailed roster
        $targets_to_update = array_filter( array_unique( array( $class_id, $actual_log_id ) ) );
        $display_label = $user_id ? ( get_userdata( $user_id ) ? get_userdata( $user_id )->display_name : 'Student #' . $user_id ) : ( ! empty( $guest_name ) ? $guest_name : 'Guest' );
        $email_label   = $user_id ? ( get_userdata( $user_id ) ? get_userdata( $user_id )->user_email : '' ) : ( ( isset( $guest_name ) && is_email( $guest_name ) ) ? $guest_name : '' );

        foreach ( $targets_to_update as $target_id ) {
            $class_attendance = (int) get_post_meta( $target_id, '_gh_attendance_count', true );
            update_post_meta( $target_id, '_gh_attendance_count', $class_attendance + 1 );

            $attendee_list = get_post_meta( $target_id, '_gh_attendees', true );
            if ( ! is_array( $attendee_list ) ) {
                $attendee_list = array();
            }
            $attendee_identifier = $user_id ? $user_id : ( isset( $guest_name ) ? $guest_name : 'Guest' );
            if ( ! in_array( $attendee_identifier, $attendee_list, true ) ) {
                $attendee_list[] = $attendee_identifier;
                update_post_meta( $target_id, '_gh_attendees', $attendee_list );
            }

            $details = get_post_meta( $target_id, '_gh_attendees_details', true );
            if ( ! is_array( $details ) ) {
                $details = array();
            }
            $details[] = array(
                'user_id' => $user_id,
                'name'    => $display_label,
                'email'   => $email_label,
                'mode'    => $mode,
                'time'    => current_time( 'mysql' ),
            );
            update_post_meta( $target_id, '_gh_attendees_details', $details );
        }

        if ( class_exists( 'GH_Portal_Cache' ) ) {
            GH_Portal_Cache::flush_tutor_cache();
            if ( $user_id ) GH_Portal_Cache::flush_student_cache( $user_id, $course_id );
        }
        wp_send_json_success( array(
            'message'  => __( 'Attendance recorded successfully!', 'growth-hub' ),
            'class_id' => $class_id,
        ) );
    }

    /**
     * Handle Weekly Pulse submission (Rating 1-5, Pace, Comments)
     */
    public static function handle_pulse() {
        check_ajax_referer( 'gh_checkin_nonce', 'nonce' );

        $class_id     = isset( $_POST['class_id'] ) ? absint( $_POST['class_id'] ) : 0;
        $user_id      = get_current_user_id();
        $is_class_log = ( $class_id > 0 && 'gh_class_log' === get_post_type( $class_id ) );

        $course_id = $is_class_log ? absint( get_post_meta( $class_id, '_gh_course_id', true ) ) : 0;
        if ( ! $course_id && isset( $_POST['course_id'] ) ) {
            $course_id = absint( $_POST['course_id'] );
        }

        $rating = isset( $_POST['rating'] ) ? min( 5, max( 1, floatval( $_POST['rating'] ) ) ) : 5.0;
        $pace   = isset( $_POST['pace'] ) && in_array( $_POST['pace'], array( 'too_slow', 'about_right', 'too_fast' ), true ) ? $_POST['pace'] : 'about_right';
        $notes  = isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '';

        // Save learner rating & comment for this course
        if ( $user_id && $course_id ) {
            update_user_meta( $user_id, '_gh_learner_rating_' . $course_id, $rating );
            if ( '' !== $notes ) {
                update_user_meta( $user_id, '_gh_learner_comment_' . $course_id, $notes );
            }
        }

        // Save class log rating and comments when tied to an actual class log post
        if ( $is_class_log ) {
            $ratings = get_post_meta( $class_id, '_gh_pulse_ratings', true );
            if ( ! is_array( $ratings ) ) {
                $ratings = array();
            }
            $ratings[] = array(
                'rating'    => $rating,
                'pace'      => $pace,
                'notes'     => $notes,
                'user_id'   => $user_id,
                'timestamp' => current_time( 'mysql' ),
            );
            update_post_meta( $class_id, '_gh_pulse_ratings', $ratings );

            // Recalculate average class rating
            $score_sum = 0;
            foreach ( $ratings as $r ) {
                $score_sum += floatval( $r['rating'] );
            }
            $avg_score = round( $score_sum / count( $ratings ), 1 );
            update_post_meta( $class_id, '_gh_class_rating', $avg_score );
        }

        wp_send_json_success( array(
            'message'   => __( 'Thank you! Your weekly rating has been recorded.', 'growth-hub' ),
            'rating'    => $rating,
            'pace'      => $pace,
            'notes'     => $notes,
            'course_id' => $course_id,
        ) );
    }

    /**
     * Handle absence reason ("Not in class today? Tell us why")
     */
    public static function handle_absence() {
        check_ajax_referer( 'gh_checkin_nonce', 'nonce' );

        $class_id = isset( $_POST['class_id'] ) ? absint( $_POST['class_id'] ) : 0;
        $user_id  = get_current_user_id();
        $reason   = isset( $_POST['reason'] ) ? sanitize_textarea_field( $_POST['reason'] ) : '';

        if ( $class_id ) {
            $absences = get_post_meta( $class_id, '_gh_absence_reports', true );
            if ( ! is_array( $absences ) ) {
                $absences = array();
            }
            $absences[] = array(
                'user_id'   => $user_id,
                'reason'    => $reason,
                'timestamp' => current_time( 'mysql' ),
            );
            update_post_meta( $class_id, '_gh_absence_reports', $absences );
        }

        wp_send_json_success( array(
            'message' => __( 'Reason logged. The Ops and BD Manager has been notified.', 'growth-hub' ),
        ) );
    }

    /**
     * Render Check-in Shortcode [growth_hub_checkin]
     */
    public static function render_shortcode( $atts ) {
        ob_start();
        include GH_PORTAL_PATH . 'templates/learner/checkin.php';
        return ob_get_clean();
    }
}

GH_Portal_Checkin::init();

