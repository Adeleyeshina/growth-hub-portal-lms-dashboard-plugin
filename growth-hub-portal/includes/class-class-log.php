<?php
/**
 * Class Log Post Type & Submission Handler
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class GH_Portal_Class_Log {

    public static function init() {
        add_action( 'init', array( __CLASS__, 'register_post_type' ) );
        add_action( 'wp_ajax_gh_submit_class_log', array( __CLASS__, 'handle_ajax_submission' ) );
        add_action( 'admin_post_gh_submit_class_log', array( __CLASS__, 'handle_post_submission' ) );
        add_action( 'wp_ajax_gh_toggle_class_attendance_status', array( __CLASS__, 'handle_toggle_attendance_status' ) );

        // Custom Admin Columns for Class Logs
        add_filter( 'manage_gh_class_log_posts_columns', array( __CLASS__, 'filter_admin_columns' ) );
        add_action( 'manage_gh_class_log_posts_custom_column', array( __CLASS__, 'render_admin_column' ), 10, 2 );
        add_action( 'add_meta_boxes', array( __CLASS__, 'register_metaboxes' ) );
    }

    public static function register_post_type() {
        register_post_type( 'gh_class_log', array(
            'labels' => array(
                'name'               => __( 'Class Logs', 'growth-hub' ),
                'singular_name'      => __( 'Class Log', 'growth-hub' ),
                'add_new'            => __( 'Add New Log', 'growth-hub' ),
                'add_new_item'       => __( 'Add New Class Log', 'growth-hub' ),
                'edit_item'          => __( 'Edit Class Log', 'growth-hub' ),
                'new_item'           => __( 'New Class Log', 'growth-hub' ),
                'view_item'          => __( 'View Class Log', 'growth-hub' ),
                'search_items'       => __( 'Search Class Logs', 'growth-hub' ),
                'not_found'          => __( 'No class logs found', 'growth-hub' ),
            ),
            'public'              => false,
            'show_ui'             => true,
            'show_in_menu'        => true,
            'menu_icon'           => 'dashicons-clipboard',
            'supports'            => array( 'title', 'editor', 'author', 'custom-fields' ),
            'capability_type'     => 'post',
            'map_meta_cap'        => true,
        ) );
    }

    /**
     * Get tutor's week statistics for the right sidebar card
     */
    public static function get_tutor_week_stats( $user_id = 0 ) {
        if ( ! $user_id ) {
            $user_id = get_current_user_id();
        }

        // Get count of logged classes by this tutor this week (Monday to Sunday)
        $start_of_week = strtotime( 'monday this week 00:00:00' );
        $end_of_week   = strtotime( 'sunday this week 23:59:59' );

        $logs = get_posts( array(
            'post_type'      => 'gh_class_log',
            'post_status'    => array( 'publish' ),
            'author'         => $user_id,
            'date_query'     => array(
                array(
                    'after'     => date( 'Y-m-d H:i:s', $start_of_week ),
                    'before'    => date( 'Y-m-d H:i:s', $end_of_week ),
                    'inclusive' => true,
                ),
            ),
            'posts_per_page' => 100,
            'fields'         => 'ids',
        ) );

        $logged_count = count( $logs );

        // Planned target can be retrieved from mentor profile meta, default to 5
        $planned_target = (int) get_user_meta( $user_id, 'gh_weekly_classes_planned', true );
        if ( ! $planned_target ) {
            $planned_target = 5;
        }

        $still_to_log = max( 0, $planned_target - $logged_count );

        return array(
            'planned'  => $planned_target,
            'logged'   => $logged_count,
            'still'    => $still_to_log,
        );
    }

    /**
     * Get instructor's courses
     */
    public static function get_instructor_courses( $user_id = 0 ) {
        if ( ! $user_id ) {
            $user_id = get_current_user_id();
        }

        if ( current_user_can( 'administrator' ) ) {
            return get_posts( array(
                'post_type'      => 'courses',
                'post_status'    => 'publish',
                'posts_per_page' => 100,
                'orderby'        => 'title',
                'order'          => 'ASC',
            ) );
        }

        $merged_map = array();

        // 1. Tutor LMS native helper
        if ( function_exists( 'tutor_utils' ) && method_exists( tutor_utils(), 'get_courses_by_instructor' ) ) {
            $native_courses = tutor_utils()->get_courses_by_instructor( $user_id, array( 'publish' ) );
            if ( ! empty( $native_courses ) && is_array( $native_courses ) ) {
                foreach ( $native_courses as $nc ) {
                    $nc_obj = is_object( $nc ) ? $nc : get_post( $nc );
                    if ( $nc_obj && 'publish' === $nc_obj->post_status ) {
                        $merged_map[ $nc_obj->ID ] = $nc_obj;
                    }
                }
            }
        }

        // 2. Authored courses
        $authored = get_posts( array(
            'post_type'      => 'courses',
            'post_status'    => 'publish',
            'posts_per_page' => 100,
            'author'         => $user_id,
            'orderby'        => 'title',
            'order'          => 'ASC',
        ) );
        if ( ! empty( $authored ) ) {
            foreach ( $authored as $c ) {
                $merged_map[ $c->ID ] = $c;
            }
        }

        // 3. Multi-instructor courses (_tutor_instructor_course meta)
        $assigned = get_posts( array(
            'post_type'      => 'courses',
            'post_status'    => 'publish',
            'posts_per_page' => 100,
            'meta_query'     => array(
                array(
                    'key'     => '_tutor_instructor_course',
                    'value'   => $user_id,
                    'compare' => '=',
                ),
            ),
            'orderby'        => 'title',
            'order'          => 'ASC',
        ) );
        if ( ! empty( $assigned ) ) {
            foreach ( $assigned as $c ) {
                $merged_map[ $c->ID ] = $c;
            }
        }

        return array_values( $merged_map );
    }

    /**
     * Save class log logic
     */
    public static function save_class_log( $data, $user_id = 0 ) {
        if ( ! $user_id ) {
            $user_id = get_current_user_id();
        }

        $course_id   = isset( $data['course_id'] ) ? intval( $data['course_id'] ) : 0;
        $cohort      = isset( $data['cohort'] ) ? sanitize_text_field( $data['cohort'] ) : '';
        $week_number = isset( $data['week_number'] ) ? sanitize_text_field( $data['week_number'] ) : '';
        $class_date  = isset( $data['class_date'] ) ? sanitize_text_field( $data['class_date'] ) : date( 'Y-m-d' );
        $duration    = isset( $data['duration'] ) ? intval( $data['duration'] ) : 90;
        $mode        = isset( $data['mode'] ) && in_array( $data['mode'], array( 'physical', 'virtual' ), true ) ? $data['mode'] : 'virtual';
        $is_planned  = isset( $data['is_planned'] ) && '0' === $data['is_planned'] ? 0 : 1;
        $topic       = isset( $data['topic'] ) ? sanitize_text_field( $data['topic'] ) : '';
        $notes       = isset( $data['notes'] ) ? sanitize_textarea_field( $data['notes'] ) : '';
        $status      = isset( $data['status'] ) && 'draft' === $data['status'] ? 'draft' : 'publish';

        $course_title = $course_id ? get_the_title( $course_id ) : __( 'Class', 'growth-hub' );
        $post_title   = sprintf( '%s - %s (%s)', $course_title, $topic ? $topic : $week_number, $class_date );

        $post_id = wp_insert_post( array(
            'post_type'    => 'gh_class_log',
            'post_title'   => $post_title,
            'post_content' => $notes,
            'post_status'  => $status,
            'post_author'  => $user_id,
        ) );

        if ( is_wp_error( $post_id ) ) {
            return $post_id;
        }

        // Save meta fields matching Figma specification
        update_post_meta( $post_id, '_gh_course_id', $course_id );
        update_post_meta( $post_id, '_gh_cohort', $cohort );
        update_post_meta( $post_id, '_gh_week_number', $week_number );
        update_post_meta( $post_id, '_gh_class_date', $class_date );
        update_post_meta( $post_id, '_gh_duration_minutes', $duration );
        update_post_meta( $post_id, '_gh_mode', $mode );
        update_post_meta( $post_id, '_gh_is_planned', $is_planned );
        update_post_meta( $post_id, '_gh_topic', $topic );
        update_post_meta( $post_id, '_gh_logged_at', current_time( 'mysql' ) );

        // Fire action for attendance pulse & automation (Section 4.2 / Section 7.5 in PRD)
        do_action( 'gh_class_log_submitted', $post_id, $data, $user_id );

        return $post_id;
    }

    public static function handle_ajax_submission() {
        check_ajax_referer( 'gh_save_class_log_nonce', 'nonce' );

        if ( ! is_user_logged_in() ) {
            wp_send_json_error( array( 'message' => __( 'You must be logged in to log a class.', 'growth-hub' ) ) );
        }

        $result = self::save_class_log( $_POST, get_current_user_id() );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
        }

        wp_send_json_success( array(
            'message' => __( 'Class log submitted successfully! Learners can now submit attendance check-ins.', 'growth-hub' ),
            'post_id' => $result,
        ) );
    }

    public static function handle_post_submission() {
        if ( ! isset( $_POST['gh_log_nonce'] ) || ! wp_verify_nonce( $_POST['gh_log_nonce'], 'gh_save_class_log' ) ) {
            wp_die( 'Security check failed.' );
        }

        if ( ! is_user_logged_in() ) {
            wp_die( 'You must be logged in.' );
        }

        $result = self::save_class_log( $_POST, get_current_user_id() );

        $redirect = wp_get_referer() ? wp_get_referer() : home_url( '/dashboard/class-log/' );
        if ( ! is_wp_error( $result ) ) {
            $redirect = add_query_arg( array(
                'gh_success'      => '1',
                'logged_class_id' => $result,
            ), $redirect );
        } else {
            $redirect = add_query_arg( 'gh_error', urlencode( $result->get_error_message() ), $redirect );
        }

        wp_safe_redirect( $redirect );
        exit;
    }

    /**
     * Define custom admin columns for Class Logs
     */
    public static function filter_admin_columns( $columns ) {
        $new_cols = array();
        if ( isset( $columns['cb'] ) ) {
            $new_cols['cb'] = $columns['cb'];
        }
        $new_cols['title']       = __( 'Topic Covered', 'growth-hub' );
        $new_cols['course']      = __( 'Course', 'growth-hub' );
        $new_cols['week']        = __( 'Week', 'growth-hub' );
        $new_cols['mode']        = __( 'Mode', 'growth-hub' );
        $new_cols['class_date']  = __( 'Class Date', 'growth-hub' );
        $new_cols['attendees']   = __( 'Checked In', 'growth-hub' );
        $new_cols['author']      = __( 'Tutor', 'growth-hub' );
        if ( isset( $columns['date'] ) ) {
            $new_cols['date'] = $columns['date'];
        }
        return $new_cols;
    }

    /**
     * Render custom admin columns for Class Logs
     */
    public static function render_admin_column( $column, $post_id ) {
        switch ( $column ) {
            case 'course':
                $course_id = get_post_meta( $post_id, '_gh_course_id', true );
                echo $course_id ? esc_html( get_the_title( $course_id ) ) : '&mdash;';
                break;
            case 'week':
                $week = get_post_meta( $post_id, '_gh_week_number', true );
                echo $week ? esc_html( $week ) : '&mdash;';
                break;
            case 'mode':
                $mode = get_post_meta( $post_id, '_gh_mode', true );
                $badge_color = 'virtual' === $mode ? '#10B981' : '#632FD1';
                echo '<span style="display:inline-block; padding:2px 8px; border-radius:12px; font-size:11px; font-weight:600; color:#fff; background:' . esc_attr( $badge_color ) . ';">' . esc_html( ucfirst( $mode ? $mode : 'physical' ) ) . '</span>';
                break;
            case 'class_date':
                $date = get_post_meta( $post_id, '_gh_class_date', true );
                $duration = get_post_meta( $post_id, '_gh_duration_minutes', true );
                echo esc_html( $date ? date_i18n( 'M j, Y', strtotime( $date ) ) : '&mdash;' );
                if ( $duration ) {
                    echo ' <span style="color:#6B7280; font-size:11px;">(' . esc_html( $duration ) . 'm)</span>';
                }
                break;
            case 'attendees':
                $count = (int) get_post_meta( $post_id, '_gh_attendance_count', true );
                $details = get_post_meta( $post_id, '_gh_attendees_details', true );
                $attendees = get_post_meta( $post_id, '_gh_attendees', true );
                $actual_count = ! empty( $details ) ? count( $details ) : ( ! empty( $attendees ) ? count( $attendees ) : $count );
                echo '<strong style="color:#1B1240;">' . esc_html( $actual_count ) . '</strong> ' . esc_html__( 'learner(s)', 'growth-hub' );
                if ( ! empty( $details ) && is_array( $details ) ) {
                    $names = array_slice( wp_list_pluck( $details, 'name' ), 0, 3 );
                    echo '<br><span style="font-size:11px; color:#6B7280;">' . esc_html( implode( ', ', $names ) );
                    if ( count( $details ) > 3 ) {
                        echo ' ' . sprintf( esc_html__( '+%d more', 'growth-hub' ), count( $details ) - 3 );
                    }
                    echo '</span>';
                } elseif ( ! empty( $attendees ) && is_array( $attendees ) ) {
                    $names = array();
                    foreach ( array_slice( $attendees, 0, 3 ) as $att_id ) {
                        if ( is_numeric( $att_id ) ) {
                            $u = get_userdata( $att_id );
                            $names[] = $u ? $u->display_name : 'Student #' . $att_id;
                        } else {
                            $names[] = $att_id;
                        }
                    }
                    echo '<br><span style="font-size:11px; color:#6B7280;">' . esc_html( implode( ', ', $names ) ) . '</span>';
                }
                break;
        }
    }

    /**
     * Register attendance metabox in Class Log edit screen
     */
    public static function register_metaboxes() {
        add_meta_box(
            'gh_class_log_attendees_box',
            __( 'Checked-in Learners & Attendance Record', 'growth-hub' ),
            array( __CLASS__, 'render_attendees_metabox' ),
            'gh_class_log',
            'normal',
            'high'
        );
    }

    /**
     * Render attendance metabox in Class Log edit screen
     */
    public static function render_attendees_metabox( $post ) {
        $details = get_post_meta( $post->ID, '_gh_attendees_details', true );
        $attendees = get_post_meta( $post->ID, '_gh_attendees', true );

        if ( empty( $details ) && empty( $attendees ) ) {
            echo '<p style="color:#6B7280; padding:10px 0;">' . esc_html__( 'No learners have checked in for this session yet.', 'growth-hub' ) . '</p>';
            return;
        }

        echo '<table class="widefat striped" style="margin-top:8px;">';
        echo '<thead><tr><th>' . esc_html__( 'Learner Name', 'growth-hub' ) . '</th><th>' . esc_html__( 'Email / User ID', 'growth-hub' ) . '</th><th>' . esc_html__( 'Check-in Mode', 'growth-hub' ) . '</th><th>' . esc_html__( 'Timestamp', 'growth-hub' ) . '</th></tr></thead><tbody>';

        if ( ! empty( $details ) && is_array( $details ) ) {
            foreach ( $details as $row ) {
                echo '<tr>';
                echo '<td><strong>' . esc_html( $row['name'] ) . '</strong></td>';
                echo '<td>' . esc_html( ! empty( $row['email'] ) ? $row['email'] : ( ! empty( $row['user_id'] ) ? 'ID #' . $row['user_id'] : '&mdash;' ) ) . '</td>';
                echo '<td><span style="display:inline-block; padding:2px 8px; border-radius:10px; font-size:11px; font-weight:600; color:#fff; background:' . ( 'virtual' === $row['mode'] ? '#10B981' : '#632FD1' ) . ';">' . esc_html( ucfirst( $row['mode'] ) ) . '</span></td>';
                echo '<td>' . esc_html( ! empty( $row['time'] ) ? date_i18n( 'M j, Y H:i', strtotime( $row['time'] ) ) : '&mdash;' ) . '</td>';
                echo '</tr>';
            }
        } elseif ( ! empty( $attendees ) && is_array( $attendees ) ) {
            foreach ( $attendees as $att_id ) {
                $name = 'Guest';
                $email = '&mdash;';
                if ( is_numeric( $att_id ) ) {
                    $u = get_userdata( $att_id );
                    if ( $u ) {
                        $name = $u->display_name;
                        $email = $u->user_email;
                    }
                } else {
                    $name = $att_id;
                }
                echo '<tr>';
                echo '<td><strong>' . esc_html( $name ) . '</strong></td>';
                echo '<td>' . esc_html( $email ) . '</td>';
                echo '<td>' . esc_html__( 'Physical / QR', 'growth-hub' ) . '</td>';
                echo '<td>&mdash;</td>';
                echo '</tr>';
            }
        }
        echo '</tbody></table>';
    }

    /**
     * AJAX handler to toggle Class Attendance open / closed
     */
    public static function handle_toggle_attendance_status() {
        check_ajax_referer( 'gh_class_log_action', 'nonce' );

        $log_id = isset( $_POST['log_id'] ) ? absint( $_POST['log_id'] ) : 0;
        if ( ! $log_id ) {
            wp_send_json_error( array( 'message' => __( 'Invalid class log ID.', 'growth-hub' ) ) );
        }

        $log_post = get_post( $log_id );
        if ( ! $log_post || 'gh_class_log' !== $log_post->post_type ) {
            wp_send_json_error( array( 'message' => __( 'Class session not found.', 'growth-hub' ) ) );
        }

        $user_id = get_current_user_id();
        if ( ! current_user_can( 'administrator' ) && (int) $log_post->post_author !== $user_id ) {
            wp_send_json_error( array( 'message' => __( 'You do not have permission to manage this class session.', 'growth-hub' ) ) );
        }

        $current_status = get_post_meta( $log_id, '_gh_checkin_status', true );
        $new_status = ( 'closed' === $current_status ) ? 'open' : 'closed';
        update_post_meta( $log_id, '_gh_checkin_status', $new_status );

        $course_id = get_post_meta( $log_id, '_gh_course_id', true );
        if ( $course_id ) {
            update_post_meta( $course_id, '_gh_checkin_status', $new_status );
        }

        wp_send_json_success( array(
            'new_status' => $new_status,
            'message'    => ( 'closed' === $new_status ) 
                ? __( 'Attendance check-in is now CLOSED. Learners cannot check in with this link anymore.', 'growth-hub' )
                : __( 'Attendance check-in is now RE-OPENED for learners.', 'growth-hub' ),
        ) );
    }
}

GH_Portal_Class_Log::init();

