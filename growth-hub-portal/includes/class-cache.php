<?php
/**
 * Growth Hub Portal - Transient Caching & Performance Engine
 *
 * Prevents 502 Bad Gateway timeouts by:
 * - Caching expensive database aggregations, metric calculations, and course structures.
 * - Providing automatic cache invalidation hooks when classes are logged or attendance is marked.
 * - Enforcing query ceilings so PHP-FPM never runs out of memory or execution time.
 *
 * @package GrowthHubPortal
 * @author Adeleye Shina
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class GH_Portal_Cache {

    const PREFIX = 'gh_c_';
    const DEFAULT_TTL = 600; // 10 minutes

    public static function init() {
        // Auto-invalidation hooks
        add_action( 'gh_class_log_submitted', array( __CLASS__, 'invalidate_on_class_log' ), 10, 3 );
        add_action( 'save_post_gh_class_log', array( __CLASS__, 'invalidate_on_class_log_post' ), 10, 2 );
        add_action( 'save_post_courses', array( __CLASS__, 'invalidate_courses_cache' ), 10, 2 );
        add_action( 'tutor_after_enrollment', array( __CLASS__, 'invalidate_enrollment_cache' ), 10, 2 );
        add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'invalidate_order_cache' ), 10, 1 );
    }

    /**
     * Get cached transient with safe prefix
     */
    public static function get( $key ) {
        // Allow disabling cache via constant or URL for debugging if admin
        if ( defined( 'GH_DISABLE_CACHE' ) && GH_DISABLE_CACHE ) {
            return false;
        }
        if ( isset( $_GET['nocache'] ) && current_user_can( 'administrator' ) ) {
            return false;
        }

        $transient_key = self::sanitize_key( $key );
        return get_transient( $transient_key );
    }

    /**
     * Set transient with safe prefix and TTL
     */
    public static function set( $key, $data, $ttl = self::DEFAULT_TTL ) {
        if ( empty( $data ) && ! is_numeric( $data ) && ! is_array( $data ) ) {
            return false;
        }
        $transient_key = self::sanitize_key( $key );
        return set_transient( $transient_key, $data, absint( $ttl ) );
    }

    /**
     * Delete transient
     */
    public static function delete( $key ) {
        $transient_key = self::sanitize_key( $key );
        return delete_transient( $transient_key );
    }

    /**
     * Sanitize key ensuring it stays under 45 characters (WordPress transient key limit)
     */
    private static function sanitize_key( $key ) {
        $raw = self::PREFIX . $key;
        if ( strlen( $raw ) > 40 ) {
            return self::PREFIX . md5( $raw );
        }
        return preg_replace( '/[^a-zA-Z0-9_\-]/', '_', $raw );
    }

    /**
     * Cache Invalidation: On new class log submission
     */
    public static function invalidate_on_class_log( $post_id, $data, $user_id ) {
        $course_id = isset( $data['course_id'] ) ? absint( $data['course_id'] ) : 0;
        self::flush_tutor_cache( $user_id, $course_id );
        self::flush_cohort_cache();
    }

    /**
     * Cache Invalidation: On saving class log post in admin or frontend
     */
    public static function invalidate_on_class_log_post( $post_id, $post ) {
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
        $course_id = (int) get_post_meta( $post_id, '_gh_course_id', true );
        $author_id = $post ? $post->post_author : 0;
        self::flush_tutor_cache( $author_id, $course_id );
        self::flush_cohort_cache();
    }

    /**
     * Invalidate tutor dashboard caches
     */
    public static function flush_tutor_cache( $tutor_id = 0, $course_id = 0 ) {
        global $wpdb;
        // Fast wildcard transient flush for Growth Hub keys
        $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_gh_c_%' OR option_name LIKE '_transient_timeout_gh_c_%'" );
    }

    /**
     * Invalidate student dashboard caches
     */
    public static function flush_student_cache( $student_id = 0, $course_id = 0 ) {
        if ( $student_id ) {
            self::delete( 'stu_chk_' . $student_id . '_' . $course_id );
            self::delete( 'stu_dash_' . $student_id );
            self::delete( 'stu_courses_' . $student_id );
        }
    }

    /**
     * Invalidate cohort delivery caches
     */
    public static function flush_cohort_cache() {
        self::delete( 'cohort_delivery_stats' );
        self::delete( 'cohort_all_programmes' );
    }

    /**
     * Invalidate courses cache
     */
    public static function invalidate_courses_cache( $post_id, $post ) {
        self::delete( 'all_academy_courses' );
        self::delete( 'cohort_all_programmes' );
        if ( $post_id ) {
            self::delete( 'curriculum_' . $post_id );
        }
    }

    /**
     * Invalidate enrollment cache
     */
    public static function invalidate_enrollment_cache( $course_id, $user_id ) {
        self::flush_student_cache( $user_id, $course_id );
    }

    /**
     * Invalidate WooCommerce order cache
     */
    public static function invalidate_order_cache( $order_id ) {
        $order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
        if ( $order && method_exists( $order, 'get_customer_id' ) ) {
            $user_id = $order->get_customer_id();
            if ( $user_id ) {
                self::flush_student_cache( $user_id );
            }
        }
    }
}

GH_Portal_Cache::init();
