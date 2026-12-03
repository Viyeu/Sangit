<?php
// Exact extracted methods from production source; other dependencies isolated for QA.
final class QA_Bridge_List {
    private static function normalize_post_type($type){if($type!=='post')throw new RuntimeException('fixture only');return $type;}
    private static function list_items( $args ) {
        $post_type = self::normalize_post_type( isset( $args['postType'] ) ? $args['postType'] : 'post' );
        if ( is_wp_error( $post_type ) ) {
            return $post_type;
        }
        $limit = isset( $args['limit'] ) ? max( 1, min( 100, (int) $args['limit'] ) ) : 20;
        $page  = isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1;
        $query = new WP_Query( array(
            'post_type' => $post_type,
            'post_status' => isset( $args['status'] ) ? sanitize_key( $args['status'] ) : 'any',
            's' => isset( $args['search'] ) ? sanitize_text_field( $args['search'] ) : '',
            'posts_per_page' => $limit,
            'paged' => $page,
            'orderby' => 'modified',
            'order' => 'DESC',
            'no_found_rows' => false,
        ) );
        $items = array();
        foreach ( $query->posts as $post ) {
            $items[] = array(
                'id' => (int) $post->ID,
                'postType' => $post->post_type,
                'status' => $post->post_status,
                'title' => get_the_title( $post ),
                'slug' => $post->post_name,
                'modifiedGmt' => $post->post_modified_gmt,
                'url' => get_permalink( $post ),
            );
        }
        return array( 'items' => $items, 'page' => $page, 'pages' => (int) $query->max_num_pages, 'total' => (int) $query->found_posts );
    }

    public static function read($page){return self::list_items(['postType'=>'post','status'=>'publish','limit'=>100,'page'=>$page]);}
}
final class AISEOS_SEO_Site_Config {
    public static function noindex_ids() {
        $ids = [64122, 62709, 57272, 1959, 10, 11, 34835, 29635, 28582, 27316, 28502, 28358, 26033, 30627, 59591, 59429, 29564];
        $saved = get_option('aiseos_site_noindex_ids', $ids);
        return array_values(array_unique(array_filter(array_map('absint', (array) apply_filters('aiseos_site_noindex_ids', $saved)))));
    }

}
