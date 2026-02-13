<?php
/**
 * Community Integration (BuddyPress, bbPress) for Agenium.
 *
 * @package Agenium_Agent
 */

defined( 'ABSPATH' ) || exit;

class Agenium_Integration_Community extends Agenium_Integration_Base {

	protected string $slug = 'community';

	protected function init(): void {
		// Fire events on new forum topics/replies.
		add_action( 'bbp_new_topic', [ $this, 'on_new_topic' ], 10, 4 );
		add_action( 'bbp_new_reply', [ $this, 'on_new_reply' ], 10, 5 );
		// BuddyPress activity.
		add_action( 'bp_activity_posted_update', [ $this, 'on_activity_update' ], 10, 3 );
	}

	public function register_routes(): void {
		// List forums.
		$this->register_route( 'forums', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_forums' ],
			'permission_callback' => [ $this, 'permission_callback' ],
		] );

		// Get topics from a forum.
		$this->register_route( 'topics', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_topics' ],
			'permission_callback' => [ $this, 'permission_callback' ],
			'args'                => [
				'forum_id' => [ 'type' => 'integer' ],
				'per_page' => [ 'type' => 'integer', 'default' => 10 ],
			],
		] );

		// Create a topic or reply.
		$this->register_route( 'post', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'create_post' ],
			'permission_callback' => [ $this, 'permission_callback' ],
			'args'                => [
				'type'     => [ 'required' => true, 'type' => 'string', 'enum' => [ 'topic', 'reply' ] ],
				'forum_id' => [ 'type' => 'integer' ],
				'topic_id' => [ 'type' => 'integer' ],
				'title'    => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
				'content'  => [ 'required' => true, 'type' => 'string', 'sanitize_callback' => 'wp_kses_post' ],
			],
		] );

		// BuddyPress activity stream.
		$this->register_route( 'activity', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'get_activity' ],
			'permission_callback' => [ $this, 'permission_callback' ],
			'args'                => [
				'per_page' => [ 'type' => 'integer', 'default' => 20 ],
				'user_id'  => [ 'type' => 'integer' ],
			],
		] );

		// Post to BuddyPress activity.
		$this->register_route( 'activity', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'post_activity' ],
			'permission_callback' => [ $this, 'permission_callback' ],
			'args'                => [
				'user_id' => [ 'required' => true, 'type' => 'integer' ],
				'content' => [ 'required' => true, 'type' => 'string', 'sanitize_callback' => 'wp_kses_post' ],
			],
		] );
	}

	public function get_capabilities(): array {
		$caps = [ 'community' ];
		if ( class_exists( 'bbPress' ) ) {
			$caps[] = 'community.bbpress';
		}
		if ( class_exists( 'BuddyPress' ) ) {
			$caps[] = 'community.buddypress';
		}
		return $caps;
	}

	public function get_card_info(): array {
		$providers = [];
		if ( class_exists( 'bbPress' ) ) {
			$providers[] = 'bbpress';
		}
		if ( class_exists( 'BuddyPress' ) ) {
			$providers[] = 'buddypress';
		}

		return [
			'version'   => '1.0',
			'features'  => [ 'forums', 'topics', 'replies', 'activity' ],
			'providers' => $providers,
		];
	}

	public function get_endpoints(): array {
		return [
			'forums'   => 'List forums',
			'topics'   => 'Get forum topics',
			'post'     => 'Create topic or reply',
			'activity' => 'BuddyPress activity stream',
		];
	}

	public function get_forums( WP_REST_Request $request ): WP_REST_Response {
		if ( ! function_exists( 'bbp_get_forum_post_type' ) ) {
			return new WP_REST_Response( [ 'error' => 'bbPress not available.' ], 400 );
		}

		$forums = get_posts( [
			'post_type'      => bbp_get_forum_post_type(),
			'posts_per_page' => 100,
			'post_status'    => 'publish',
		] );

		$result = [];
		foreach ( $forums as $forum ) {
			$result[] = [
				'id'          => $forum->ID,
				'title'       => $forum->post_title,
				'description' => $forum->post_content,
				'topic_count' => bbp_get_forum_topic_count( $forum->ID ),
				'reply_count' => bbp_get_forum_reply_count( $forum->ID ),
				'permalink'   => get_permalink( $forum->ID ),
			];
		}

		return new WP_REST_Response( [ 'forums' => $result ], 200 );
	}

	public function get_topics( WP_REST_Request $request ): WP_REST_Response {
		if ( ! function_exists( 'bbp_get_topic_post_type' ) ) {
			return new WP_REST_Response( [ 'error' => 'bbPress not available.' ], 400 );
		}

		$args = [
			'post_type'      => bbp_get_topic_post_type(),
			'posts_per_page' => $request->get_param( 'per_page' ),
			'post_status'    => 'publish',
			'orderby'        => 'date',
			'order'          => 'DESC',
		];

		if ( $request->get_param( 'forum_id' ) ) {
			$args['post_parent'] = $request->get_param( 'forum_id' );
		}

		$topics = get_posts( $args );
		$result = [];

		foreach ( $topics as $topic ) {
			$result[] = [
				'id'          => $topic->ID,
				'title'       => $topic->post_title,
				'author'      => get_the_author_meta( 'display_name', $topic->post_author ),
				'date'        => $topic->post_date,
				'reply_count' => bbp_get_topic_reply_count( $topic->ID ),
				'permalink'   => get_permalink( $topic->ID ),
			];
		}

		return new WP_REST_Response( [ 'topics' => $result ], 200 );
	}

	public function create_post( WP_REST_Request $request ): WP_REST_Response {
		$type = $request->get_param( 'type' );

		if ( 'topic' === $type ) {
			if ( ! function_exists( 'bbp_insert_topic' ) ) {
				return new WP_REST_Response( [ 'error' => 'bbPress not available.' ], 400 );
			}

			$forum_id = $request->get_param( 'forum_id' );
			if ( ! $forum_id ) {
				return new WP_REST_Response( [ 'error' => 'forum_id is required for topics.' ], 400 );
			}

			$topic_id = bbp_insert_topic( [
				'post_parent'  => $forum_id,
				'post_title'   => $request->get_param( 'title' ) ?: 'Agent Topic',
				'post_content' => wp_kses_post( $request->get_param( 'content' ) ),
			], [ 'forum_id' => $forum_id ] );

			if ( is_wp_error( $topic_id ) ) {
				return new WP_REST_Response( [ 'error' => $topic_id->get_error_message() ], 400 );
			}

			return new WP_REST_Response( [ 'topic_id' => $topic_id ], 201 );

		} elseif ( 'reply' === $type ) {
			if ( ! function_exists( 'bbp_insert_reply' ) ) {
				return new WP_REST_Response( [ 'error' => 'bbPress not available.' ], 400 );
			}

			$topic_id = $request->get_param( 'topic_id' );
			if ( ! $topic_id ) {
				return new WP_REST_Response( [ 'error' => 'topic_id is required for replies.' ], 400 );
			}

			$reply_id = bbp_insert_reply( [
				'post_parent'  => $topic_id,
				'post_content' => wp_kses_post( $request->get_param( 'content' ) ),
			], [ 'topic_id' => $topic_id ] );

			if ( is_wp_error( $reply_id ) ) {
				return new WP_REST_Response( [ 'error' => $reply_id->get_error_message() ], 400 );
			}

			return new WP_REST_Response( [ 'reply_id' => $reply_id ], 201 );
		}

		return new WP_REST_Response( [ 'error' => 'Invalid type.' ], 400 );
	}

	public function get_activity( WP_REST_Request $request ): WP_REST_Response {
		if ( ! function_exists( 'bp_activity_get' ) ) {
			return new WP_REST_Response( [ 'error' => 'BuddyPress not available.' ], 400 );
		}

		$args = [
			'per_page' => $request->get_param( 'per_page' ),
		];

		if ( $request->get_param( 'user_id' ) ) {
			$args['filter'] = [ 'user_id' => $request->get_param( 'user_id' ) ];
		}

		$activities = bp_activity_get( $args );
		$result     = [];

		if ( ! empty( $activities['activities'] ) ) {
			foreach ( $activities['activities'] as $activity ) {
				$result[] = [
					'id'        => $activity->id,
					'user_id'   => $activity->user_id,
					'component' => $activity->component,
					'type'      => $activity->type,
					'content'   => $activity->content,
					'date'      => $activity->date_recorded,
				];
			}
		}

		return new WP_REST_Response( [ 'activities' => $result ], 200 );
	}

	public function post_activity( WP_REST_Request $request ): WP_REST_Response {
		if ( ! function_exists( 'bp_activity_post_update' ) ) {
			return new WP_REST_Response( [ 'error' => 'BuddyPress not available.' ], 400 );
		}

		$activity_id = bp_activity_post_update( [
			'user_id' => $request->get_param( 'user_id' ),
			'content' => wp_kses_post( $request->get_param( 'content' ) ),
		] );

		if ( ! $activity_id ) {
			return new WP_REST_Response( [ 'error' => 'Failed to post activity.' ], 400 );
		}

		return new WP_REST_Response( [ 'activity_id' => $activity_id ], 201 );
	}

	// --- Event handlers ---

	public function on_new_topic( $topic_id, $forum_id, $anonymous_data, $topic_author ): void {
		$this->fire_agent_event( 'new_topic', [
			'topic_id' => $topic_id,
			'forum_id' => $forum_id,
			'title'    => get_the_title( $topic_id ),
			'author'   => get_the_author_meta( 'display_name', $topic_author ),
		] );
	}

	public function on_new_reply( $reply_id, $topic_id, $forum_id, $anonymous_data, $reply_author ): void {
		$this->fire_agent_event( 'new_reply', [
			'reply_id' => $reply_id,
			'topic_id' => $topic_id,
			'forum_id' => $forum_id,
			'author'   => get_the_author_meta( 'display_name', $reply_author ),
		] );
	}

	public function on_activity_update( $content, $user_id, $activity_id ): void {
		$this->fire_agent_event( 'activity_update', [
			'activity_id' => $activity_id,
			'user_id'     => $user_id,
			'content'     => $content,
		] );
	}
}
