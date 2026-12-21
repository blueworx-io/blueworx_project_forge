<?php
/**
 * The work item routes.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

namespace Blueworx\Forge\Rest;

use Blueworx\Forge\Capacity\Impact;
use Blueworx\Forge\Commerce\Assignments;
use Blueworx\Forge\Commerce\Entries;
use Blueworx\Forge\Commerce\Ledger;
use Blueworx\Forge\Commerce\Support;
use Blueworx\Forge\Commerce\WorkHours;
use Blueworx\Forge\Commerce\WorkLedger;
use Blueworx\Forge\GitHub\Client as GitHubClient;
use Blueworx\Forge\GitHub\Jobs as GitHubJobs;
use Blueworx\Forge\GitHub\Links as GitHubLinks;
use Blueworx\Forge\GitHub\Outbound as GitHubOutbound;
use Blueworx\Forge\GitHub\RepoChoice;
use Blueworx\Forge\GitHub\Repos as GitHubRepos;
use Blueworx\Forge\GitHub\Settings as GitHubSettings;
use Blueworx\Forge\Notifications\Register as Notifications;
use Blueworx\Forge\Recurring\Materialise;
use Blueworx\Forge\Slack\Notify;
use Blueworx\Forge\Tenancy\Agents;
use Blueworx\Forge\Tenancy\Capabilities;
use Blueworx\Forge\Tenancy\Clients;
use Blueworx\Forge\Tenancy\ClientSites;
use Blueworx\Forge\Tenancy\PersonReach;
use Blueworx\Forge\Tenancy\Reach;
use Blueworx\Forge\Tenancy\Users;
use Blueworx\Forge\Work\Changelog;
use Blueworx\Forge\Work\ClientMove;
use Blueworx\Forge\Work\ClientReviewer;
use Blueworx\Forge\Work\Comments;
use Blueworx\Forge\Work\Dependencies;
use Blueworx\Forge\Work\Derived;
use Blueworx\Forge\Work\Events;
use Blueworx\Forge\Work\Fields;
use Blueworx\Forge\Work\Filters;
use Blueworx\Forge\Work\GateRecords;
use Blueworx\Forge\Work\Gates;
use Blueworx\Forge\Work\Items;
use Blueworx\Forge\Work\ListMemo;
use Blueworx\Forge\Work\Levels;
use Blueworx\Forge\Work\Outcomes;
use Blueworx\Forge\Work\Returns;
use Blueworx\Forge\Work\Stages;
use Blueworx\Forge\Work\Submissions;
use Blueworx\Forge\Work\Transition;
use Blueworx\Forge\Work\Transitions;
use Blueworx\Forge\Work\Types;
use Blueworx\Forge\Work\Validate;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Work items (#96, #97) and the one route that moves them (#106).
 *
 * The board is built on these four reads and two writes, and the split between
 * them is deliberate: PATCH changes what an item *is*, and only the transition
 * route changes where it *is*. A single endpoint doing both would make a stage
 * change look like an ordinary field edit, which is exactly what the gates
 * exist to prevent.
 *
 * Since #91 the routes that move work are gated on being signed in, and then on
 * the capability the move actually needs — which is what lets a staff member
 * who is not a WordPress administrator do their job, and what refuses every
 * client role by the same door (#115).
 *
 * Since #92 the reads are too. They were held on manage() until the tenant
 * boundary existed, because opening them before anything scoped them would have
 * been a hole rather than a permission; now every route here declares the record
 * it is about, and Rest\Boundary answers for a site the caller does not reach
 * exactly as it would for an id nobody has ever used.
 */
final class WorkItemsController {

	/**
	 * Name this write is remembered under, scoped per site at the call site.
	 */
	private const CREATE_OPERATION = 'create_work_item';

	/**
	 * The ways work moves other than forwards, as route path to callback.
	 */
	private const MOVES = array(
		'return'          => 'send_back',
		'block'           => 'block',
		'unblock'         => 'unblock',
		'outcome'         => 'outcome',
		'archive'         => 'archive',
		'restore'         => 'restore',
		'delete-archived' => 'delete_archived',
		'reopen'          => 'reopen',
		'override'        => 'override',
	);

	/**
	 * Registers this controller's routes.
	 *
	 * @param string $route_namespace REST namespace.
	 */
	public static function register_routes( string $route_namespace ): void {
		Server::register_route(
			$route_namespace,
			'/work-items',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'index' ),
				'permission_callback' => array( Permissions::class, 'signed_in' ),
				'scope'               => array(
					'kind'   => Boundary::SCOPE_SITE,
					'param'  => 'client_site_id',
					'record' => 'client_site',
				),

				/*
				 * Only the site is declared. The filters are not, deliberately:
				 * they are a closed list decided by Work\Filters, and declaring
				 * each one here would be a second list of what a filter may be
				 * — kept in a different file, and wrong the first time somebody
				 * changes one of them.
				 *
				 * Nothing reaches a query unchecked as a result. Anything
				 * Work\Filters does not recognise, by name or by value, is
				 * dropped rather than applied.
				 */
				'args'                => array(
					'client_site_id' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		/*
		 * Every site's work at once, for the picker's "All clients". Its own
		 * path rather than a special value of client_site_id above, because
		 * that route is scoped to one named site and this one is a set the
		 * callback narrows with Reach — the difference SCOPE_LIST exists for.
		 * Not under /work-items/ either: anything there reads as an item id.
		 */
		Server::register_route(
			$route_namespace,
			'/work-items-all',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'index_all' ),
				'permission_callback' => array( Permissions::class, 'signed_in' ),
				'scope'               => array(
					'kind' => Boundary::SCOPE_LIST,
				),
			)
		);

		Server::register_route(
			$route_namespace,
			'/work-items',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'create' ),
				'permission_callback' => array( Permissions::class, 'signed_in' ),
				'scope'               => array(
					'kind'   => Boundary::SCOPE_SITE,
					'param'  => 'client_site_id',
					'record' => 'client_site',
				),
			)
		);

		Server::register_route(
			$route_namespace,
			'/work-items/(?P<item_id>[A-Za-z0-9_\-]+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( self::class, 'destroy' ),
				// The site's administrator and nobody else. Everyone else gets
				// the same answer as for a route that does not exist for them.
				'permission_callback' => array( Permissions::class, 'manage' ),
				'scope'               => array(
					'kind'   => Boundary::SCOPE_ITEM,
					'param'  => 'item_id',
					'record' => 'work_item',
				),
			)
		);

		Server::register_route(
			$route_namespace,
			'/work-items/(?P<item_id>[A-Za-z0-9_\-]+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'show' ),
				'permission_callback' => array( Permissions::class, 'signed_in' ),
				'scope'               => array(
					'kind'   => Boundary::SCOPE_ITEM,
					'param'  => 'item_id',
					'record' => 'work_item',
				),
			)
		);

		Server::register_route(
			$route_namespace,
			'/work-items/(?P<item_id>[A-Za-z0-9_\-]+)',
			array(
				'methods'             => 'PATCH',
				'callback'            => array( self::class, 'update' ),
				'permission_callback' => array( Permissions::class, 'signed_in' ),
				'scope'               => array(
					'kind'   => Boundary::SCOPE_ITEM,
					'param'  => 'item_id',
					'record' => 'work_item',
				),
				'args'                => array(
					Versioning::PARAM => array(
						'type'        => 'integer',
						'required'    => false,
						'description' => 'The record version this write was made against.',
					),
				),
			)
		);

		Server::register_route(
			$route_namespace,
			'/work-items/(?P<item_id>[A-Za-z0-9_\-]+)/transition',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'transition' ),
				'permission_callback' => array( Permissions::class, 'signed_in' ),
				'scope'               => array(
					'kind'   => Boundary::SCOPE_ITEM,
					'param'  => 'item_id',
					'record' => 'work_item',
				),
				'args'                => array(
					'to'              => array(
						'type'     => 'string',
						'required' => true,
					),

					/*
					 * Why an over-allocation is going ahead anyway (CAP-4). It
					 * travels with the move rather than being set on the item
					 * beforehand, because it answers the capacity picture as it
					 * stands at the moment of the move — a reason recorded when
					 * the plan was made was about a different week.
					 */
					'capacity_reason' => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
					Versioning::PARAM => array(
						'type'     => 'integer',
						'required' => false,
					),
				),
			)
		);

		Server::register_route(
			$route_namespace,
			'/work-items/(?P<item_id>[A-Za-z0-9_\-]+)/tick',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'tick' ),
				'permission_callback' => array( Permissions::class, 'signed_in' ),
				'scope'               => array(
					'kind'   => Boundary::SCOPE_ITEM,
					'param'  => 'item_id',
					'record' => 'work_item',
				),
			)
		);

		/*
		 * #390. Confirming a task's client, and moving it to another. Their
		 * own routes rather than fields on PATCH: the site is fixed for an
		 * ordinary edit, and a move has checks an edit never makes.
		 *
		 * #391. And an admin recording the client's review decision for them.
		 */
		foreach ( array(
			'confirm-client' => 'confirm_client',
			'move-client'    => 'move_client',
			'client-review'  => 'client_review',
		) as $path => $callback ) {
			Server::register_route(
				$route_namespace,
				'/work-items/(?P<item_id>[A-Za-z0-9_\-]+)/' . $path,
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, $callback ),
					'permission_callback' => array( Permissions::class, 'signed_in' ),
					'scope'               => array(
						'kind'   => Boundary::SCOPE_ITEM,
						'param'  => 'item_id',
						'record' => 'work_item',
					),
					'args'                => array(
						Versioning::PARAM => array(
							'type'     => 'integer',
							'required' => false,
						),
					),
				)
			);
		}

		/*
		 * One route per way work moves, rather than one route with a mode
		 * parameter. Each of these has different requirements — a reason, a
		 * resolution note, five blocker answers — and a single endpoint
		 * switching on a string would validate whichever set the caller
		 * happened to name.
		 */
		foreach ( self::MOVES as $path => $callback ) {
			Server::register_route(
				$route_namespace,
				'/work-items/(?P<item_id>[A-Za-z0-9_\-]+)/' . $path,
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, $callback ),
					'permission_callback' => array( Permissions::class, 'signed_in' ),
					'scope'               => array(
						'kind'   => Boundary::SCOPE_ITEM,
						'param'  => 'item_id',
						'record' => 'work_item',
					),
					'args'                => array(
						Versioning::PARAM => array(
							'type'     => 'integer',
							'required' => false,
						),
					),
				)
			);
		}

		Server::register_route(
			$route_namespace,
			'/work-items/(?P<item_id>[A-Za-z0-9_\-]+)/gate',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'record_gate' ),
				'permission_callback' => array( Permissions::class, 'signed_in' ),
				'scope'               => array(
					'kind'   => Boundary::SCOPE_ITEM,
					'param'  => 'item_id',
					'record' => 'work_item',
				),
				'args'                => array(
					'requirement' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		/*
		 * Images (2026-09-19): dropped onto the task, kept in the media
		 * library, listed on the item. A multipart upload rather than a
		 * field, because a field holds words.
		 */
		Server::register_route(
			$route_namespace,
			'/work-items/(?P<item_id>[A-Za-z0-9_\-]+)/images',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'add_image' ),
				'permission_callback' => array( Permissions::class, 'signed_in' ),
				'scope'               => array(
					'kind'   => Boundary::SCOPE_ITEM,
					'param'  => 'item_id',
					'record' => 'work_item',
				),
			)
		);

		Server::register_route(
			$route_namespace,
			'/work-items/(?P<item_id>[A-Za-z0-9_\-]+)/images/(?P<attachment_id>[0-9]+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( self::class, 'remove_image' ),
				'permission_callback' => array( Permissions::class, 'signed_in' ),
				'scope'               => array(
					'kind'   => Boundary::SCOPE_ITEM,
					'param'  => 'item_id',
					'record' => 'work_item',
				),
			)
		);

		// Documents (#569): the same shape as images, for files that are not pictures.
		Server::register_route(
			$route_namespace,
			'/work-items/(?P<item_id>[A-Za-z0-9_\-]+)/documents',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'add_document' ),
				'permission_callback' => array( Permissions::class, 'signed_in' ),
				'scope'               => array(
					'kind'   => Boundary::SCOPE_ITEM,
					'param'  => 'item_id',
					'record' => 'work_item',
				),
			)
		);

		Server::register_route(
			$route_namespace,
			'/work-items/(?P<item_id>[A-Za-z0-9_\-]+)/documents/(?P<attachment_id>[0-9]+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( self::class, 'remove_document' ),
				'permission_callback' => array( Permissions::class, 'signed_in' ),
				'scope'               => array(
					'kind'   => Boundary::SCOPE_ITEM,
					'param'  => 'item_id',
					'record' => 'work_item',
				),
			)
		);

		/*
		 * #103. Adding and removing a dependency are their own routes rather
		 * than fields on the item, because a dependency is a relationship
		 * between two records: an edit that set a list would have to decide what
		 * happens to the ones it left out, and would silently remove them.
		 */
		Server::register_route(
			$route_namespace,
			'/work-items/(?P<item_id>[A-Za-z0-9_\-]+)/dependencies',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'add_dependency' ),
				'permission_callback' => array( Permissions::class, 'signed_in' ),
				'scope'               => array(
					'kind'   => Boundary::SCOPE_ITEM,
					'param'  => 'item_id',
					'record' => 'work_item',
				),
				'args'                => array(
					'depends_on_id' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		Server::register_route(
			$route_namespace,
			'/work-items/(?P<item_id>[A-Za-z0-9_\-]+)/dependencies/(?P<dependency_id>[A-Za-z0-9_\-]+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( self::class, 'remove_dependency' ),
				'permission_callback' => array( Permissions::class, 'signed_in' ),
				'scope'               => array(
					'kind'   => Boundary::SCOPE_ITEM,
					'param'  => 'item_id',
					'record' => 'work_item',
				),
			)
		);

		Server::register_route(
			$route_namespace,
			'/gates',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'gates' ),
				// The gate definitions are the product's own rules, not anybody's
				// data. A person about to be refused a move is better off having
				// read them.
				'permission_callback' => array( Permissions::class, 'read' ),
				'scope'               => array(
					'kind'   => Boundary::SCOPE_OPEN,
					'reason' => 'The gate definitions are the product\'s own rules. A person about to be refused a move is better off having read them.',
				),
			)
		);

		Server::register_route(
			$route_namespace,
			'/stages',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'stages' ),
				// Read-only and derived from a class constant. There is nothing
				// here a visitor could not infer from the product itself.
				'permission_callback' => array( Permissions::class, 'read' ),
				'scope'               => array(
					'kind'   => Boundary::SCOPE_OPEN,
					'reason' => 'The stage registry is the product\'s own shape, derived from a class constant. Nothing in it belongs to a client.',
				),
			)
		);
	}

	/**
	 * The stage registry, as the board's columns.
	 *
	 * @return WP_REST_Response
	 */
	public static function stages(): WP_REST_Response {
		$stages = array();

		foreach ( Stages::ALL as $stage ) {
			$stages[] = array(
				'id'    => $stage,
				'label' => Stages::label( $stage ),
				'kind'  => Stages::kind( $stage ),
			);
		}

		return rest_ensure_response(
			array(
				'ok'      => true,
				'stages'  => $stages,
				// The board's columns are the linear ones: Blocked is somewhere
				// an item goes from a column, and Bug Tracking only exists for
				// bugs.
				'columns' => Stages::linear(),
			)
		);
	}

	/**
	 * The work on every site the caller reaches, together.
	 *
	 * The same narrowing, filtering and derivation as one site, done per site
	 * and joined — derive_across reads a site's whole set to work out what each
	 * item's children make it, and that stays true site by site. Each item is
	 * handed its client's and site's names, because a card on a board that
	 * spans clients has to say whose it is.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function index_all( WP_REST_Request $request ) {
		Materialise::maybe();

		// #702. Kept for a moment, and each card's checks read once per list.
		return Answers::remember(
			$request,
			static function () use ( $request ) {
				ListMemo::start();

				try {
					return self::fresh_all( $request );
				} finally {
					ListMemo::stop();
				}
			}
		);
	}

	/**
	 * All work, worked out now.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	private static function fresh_all( WP_REST_Request $request ) {
		$reach = Boundary::current();
		$sites = Reach::keep_sites( $reach, ClientSites::all( 'active' ), 'id' );
		$names = array();

		foreach ( Clients::all( null ) as $client ) {
			$names[ (string) $client['id'] ] = (string) $client['display_name'];
		}

		$narrow = self::narrowing( $request );
		$items  = array();

		// #712. The cards shown are read whole, narrowed by the database. The
		// rest of each site, which only says what children make a parent, is
		// read without anybody's writing: most of a site's work is old and
		// archived, and none of it is sent.
		$site_ids = array_map( 'strval', array_column( $sites, 'id' ) );
		$every    = Items::family_on_sites( $site_ids );
		$read     = Items::on_sites( $site_ids, $narrow );
		$shown    = array();
		$open     = array();

		foreach ( $site_ids as $site_id ) {
			$shown[ $site_id ] = $read[ $site_id ] ?? array();

			foreach ( $shown[ $site_id ] as $item ) {
				if ( empty( $item['archived'] ) ) {
					$open[] = (string) $item['id'];
				}
			}
		}

		// #712. The cards whose evidence and open questions are read in one go.
		ListMemo::cover( $open );

		// #730. And the days they are weighed for capacity over, so everybody's
		// commitments and hours behind all of them are read once, and which of
		// them check support hours, so their ledger entries are read together.
		Impact::announce( array_merge( ...array_values( $shown ) ) );
		WorkLedger::announce( array_merge( ...array_values( $shown ) ) );

		// #709. What each item waits on, when it was released and its gate
		// records, for every site in one read each rather than one per site.
		$shared = array(
			'waits'    => Dependencies::chain_on_sites( $site_ids ),
			'released' => Events::entered_on_sites( $site_ids, 'released' ),
			'records'  => GateRecords::for_items( $open ),
		);

		foreach ( $sites as $site ) {
			$site_id = (string) $site['id'];

			foreach ( self::derive_across( $site_id, $shown[ $site_id ], $every[ $site_id ] ?? array(), $shared ) as $item ) {
				$item['client_name'] = $names[ (string) $item['client_id'] ] ?? '';
				$item['site_name']   = (string) $site['name'];
				$items[]             = $item;
			}
		}

		usort(
			$items,
			static function ( array $a, array $b ): int {
				return (int) $b['created_at'] <=> (int) $a['created_at'];
			}
		);

		$filters = Filters::sanitise( (array) $request->get_params() );
		$items   = Filters::apply( $items, $filters );

		$grouping = Filters::grouping( (string) $request->get_param( 'group_by' ) );

		$answer = array(
			'ok'      => true,
			'items'   => $items,
			'total'   => count( $items ),
			'filters' => $filters,
		);

		if ( '' !== $grouping ) {
			$answer['grouping'] = $grouping;
			$answer['groups']   = Filters::group( $items, $grouping );
		}

		return rest_ensure_response( $answer );
	}

	/**
	 * What the query itself narrows on, from the request.
	 *
	 * The four columns the query can narrow on, kept as query narrowing rather
	 * than folded into the filter model: reading a site's whole history into
	 * memory to throw most of it away is not the same as asking for less.
	 * Everything else is decided by Work\Filters, over what comes back.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	private static function narrowing( WP_REST_Request $request ): array {
		$narrow = array();

		foreach ( array( 'stage', 'level', 'work_type', 'parent_id' ) as $filter ) {
			$value = $request->get_param( $filter );

			if ( is_string( $value ) && '' !== $value ) {
				$narrow[ $filter ] = $value;
			}

			// #609. A list, as the Projects page asks for projects and releases
			// together. Ignoring it read every item on every site to keep a few.
			if ( is_array( $value ) ) {
				$wanted = array_values( array_filter( $value, static fn( $one ): bool => is_string( $one ) && '' !== $one ) );

				if ( array() !== $wanted ) {
					$narrow[ $filter ] = $wanted;
				}
			}
		}

		// Archived work is out of the default view and in every report (#111),
		// so a caller has to ask for it by name.
		if ( $request->has_param( 'include_archived' ) ) {
			$narrow['include_archived'] = rest_sanitize_boolean( $request->get_param( 'include_archived' ) );
		}

		return $narrow;
	}

	/**
	 * The work on one site.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function index( WP_REST_Request $request ) {
		// Anything the schedule owes today is made before the list is read
		// (PR 3): a due day becomes a task the first time anyone looks.
		Materialise::maybe();

		// #702. Kept for a moment, and each card's checks read once per list.
		return Answers::remember(
			$request,
			static function () use ( $request ) {
				ListMemo::start();

				try {
					return self::fresh_site( $request );
				} finally {
					ListMemo::stop();
				}
			}
		);
	}

	/**
	 * The work on one site, worked out now.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	private static function fresh_site( WP_REST_Request $request ) {
		$site = ClientSites::get( (string) $request->get_param( 'client_site_id' ) );

		if ( null === $site ) {
			return Boundary::absent( 'client_site' );
		}

		$narrow = self::narrowing( $request );

		/*
		 * #123. One filter model, applied here, so that every view is rendering
		 * one answer. A view that filtered the list it was handed would be a
		 * second thing deciding what a filter means, and #124 exists because
		 * two of those disagree.
		 */
		// #712. The cards shown are read whole; the rest of the site, which only
		// says what children make a parent, is read without anybody's writing.
		$site_id = (string) $site['id'];
		$family  = Items::family_on_sites( array( $site_id ) )[ $site_id ] ?? array();
		$shown   = Items::on_sites( array( $site_id ), $narrow )[ $site_id ] ?? array();

		// #730. The days the cards are weighed for capacity over, so everybody's
		// commitments and hours behind all of them are read once, and which of
		// them check support hours, so their ledger entries are read together.
		Impact::announce( $shown );
		WorkLedger::announce( $shown );

		$filters = Filters::sanitise( (array) $request->get_params() );
		$items   = Filters::apply(
			self::derive_across( $site_id, $shown, $family ),
			$filters
		);

		$grouping = Filters::grouping( (string) $request->get_param( 'group_by' ) );

		$answer = array(
			'ok'      => true,
			'items'   => $items,

			// Counted from the same array the items came out of, so a total and
			// a list cannot disagree even in principle.
			'total'   => count( $items ),

			// Echoed back, so a screen can show what it is actually filtering by
			// rather than what it thinks it asked for.
			'filters' => $filters,
		);

		if ( '' !== $grouping ) {
			$answer['grouping'] = $grouping;
			$answer['groups']   = Filters::group( $items, $grouping );
		}

		return rest_ensure_response( $answer );
	}

	/**
	 * Fills in what each item's children make it (#101), and what it waits on
	 * (#120).
	 *
	 * Done for the whole set at once, from one extra read of the site, rather
	 * than a query per parent. A board with forty cards on it would otherwise
	 * cost forty-one queries to answer, and the board is the screen somebody
	 * leaves open all day.
	 *
	 * The child map is built from **every** item on the site, not from the
	 * filtered set: a parent's progress is what its children are, and filtering
	 * the board to one column must not change what a card says about itself.
	 *
	 * @param string                                $site_id The site.
	 * @param array<int, array<string, mixed>>      $items   The items being returned.
	 * @param array<int, array<string, mixed>>|null $family  Every item on the site, when already read.
	 * @param array<string, array<string, mixed>>   $shared  What each item waits on ('waits'), when it was
	 *                                                       released ('released') and its gate records
	 *                                                       ('records'), when already read for many sites.
	 * @return array<int, array<string, mixed>>
	 */
	private static function derive_across( string $site_id, array $items, ?array $family = null, array $shared = array() ): array {
		$family   = $family ?? Items::for_site( $site_id, array( 'include_archived' => true ) );
		$children = Derived::children_of( $family );

		/*
		 * What each item waits on, for the whole site in one read (#120). The
		 * single-item view answers this in full — both directions and a summary
		 * — but a schedule needs it for everything on screen at once, and one
		 * request per bar is not a way to draw a chart. Ids only: the titles are
		 * already in the list the caller is holding.
		 */
		$waits = $shared['waits'] ?? Dependencies::chain_on_site( $site_id );

		// #616. When released work went live, so the board can keep its
		// Released column to the last two weeks.
		$released = $shared['released'] ?? Events::entered_on_site( $site_id, 'released' );

		// Every open item's gate records in one read, for the ready-to-move icon
		// (#453), rather than a query per card.
		if ( isset( $shared['records'] ) ) {
			$records = $shared['records'];
		} else {
			$open    = array_column( array_filter( $items, static fn( array $item ): bool => empty( $item['archived'] ) ), 'id' );
			$records = GateRecords::for_items( $open );
		}

		// #712. The cards checked below, so their evidence and open questions are
		// read in one go and for these cards only.
		ListMemo::cover( array_column( array_filter( $items, static fn( array $item ): bool => empty( $item['archived'] ) ), 'id' ) );

		// #565. What each item's children make it, the same way the client board
		// is filled in.
		$items = Derived::across( $items, $family );

		foreach ( $items as $index => $item ) {
			$id = (string) $item['id'];

			$items[ $index ] = array_merge(
				$item,
				array(
					'waits_on'    => $waits[ $id ] ?? array(),
					'next_step'   => empty( $item['archived'] ) ? Transition::next_step( $item, $children[ $id ] ?? array(), $records[ $id ] ?? array() ) : null,
					'released_at' => 'released' === (string) $item['stage'] ? (int) ( $released[ $id ] ?? $item['updated_at'] ?? 0 ) : 0,
				)
			);
		}

		return $items;
	}

	/**
	 * The gate registry: every requirement of every gate.
	 *
	 * @return WP_REST_Response
	 */
	public static function gates(): WP_REST_Response {
		return rest_ensure_response(
			array(
				'ok'    => true,
				'gates' => Gates::all(),
			)
		);
	}

	/**
	 * Removes an item and everything under it. Administrators only.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function destroy( WP_REST_Request $request ) {
		$target = Items::get( (string) $request['item_id'] );

		// A project or a release goes through the archive first (#590), and
		// what was under it is kept.
		if ( null !== $target && in_array( (string) $target['level'], array( Levels::PROJECT, Levels::MILESTONE ), true ) ) {
			$refused = self::refuse_unless_archived_group( $target );

			if ( null !== $refused ) {
				return $refused;
			}

			if ( ! Items::delete_keeping_children( (string) $target['id'], get_current_user_id() ) ) {
				return Errors::rest( 'write_failed', __( 'That could not be deleted.', 'blueworx-forge' ), 500 );
			}

			return rest_ensure_response(
				array(
					'ok'      => true,
					'deleted' => 1,
				)
			);
		}

		$deleted = Items::delete( (string) $request['item_id'] );

		if ( 0 === $deleted ) {
			return Boundary::absent( 'work_item' );
		}

		return rest_ensure_response(
			array(
				'ok'      => true,
				'deleted' => $deleted,
			)
		);
	}

	/**
	 * One item, with its history.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function show( WP_REST_Request $request ) {
		$item = Items::get( (string) $request['item_id'] );

		if ( null === $item ) {
			return Boundary::absent( 'work_item' );
		}

		$children = Items::children( $item['id'] );
		$scope    = Scope::current( (string) $item['client_id'] );
		$history  = array_map( array( self::class, 'with_actor_name' ), self::history_for( $item, $scope ) );

		/*
		 * Everything a screen needs to draw the item's options, worked out here
		 * rather than by each screen inferring it. A board that decides for
		 * itself which moves exist is a second implementation of the state
		 * machine, and the two disagree the first time one of them changes.
		 */
		$readiness = array();

		foreach ( Transitions::next_from( $item['stage'], $item['work_type'], Transitions::designed( $item ) ) as $to ) {
			$readiness[ $to ] = Transition::readiness( $item, $to, $children );
		}

		return rest_ensure_response(
			array(
				'ok'            => true,

				// #101. What the children make it, filled in on the way out
				// rather than stored — there is no column for anybody to write.
				'item'          => array_merge( $item, Derived::fields( $children ) ),
				'children'      => $children,
				'history'       => $history,
				'available'     => array_keys( $readiness ),
				// What each of those moves is still waiting on, so a person can
				// see the gate before it refuses them rather than after.
				'readiness'     => $readiness,
				'returns'       => Returns::targets( $item ),
				'outcomes'      => Outcomes::available_for( $item ),
				'can_archive'   => Outcomes::may_archive( $item ),
				// #642. Making a paying client's work free asks for a reason.
				'on_support'    => Support::NONE !== self::support_state( $item ),

				/*
				 * Whether this person may go ahead with an over-allocation
				 * (CAP-4). Sent so the screen does not draw a control that was
				 * always going to be refused — being shown a way through and
				 * then told no is worse than never being shown one.
				 */
				'can_override'  => Access::allows( Capabilities::OVERRIDE, (string) $item['client_id'], $item ),
				'records'       => GateRecords::current_for( $item ),
				'comments'      => Comments::for_item( $item['id'], Scope::NONE === $scope ? Comments::SCOPE_CLIENT : $scope ),
				'scope'         => $scope,

				/*
				 * #393. The name behind each filled seat, for our own people
				 * only. The pickers list who can be assigned now; somebody
				 * already in a seat who has since left, or lost access, is not
				 * on that list and would otherwise show as nobody in particular.
				 */
				'seat_names'    => Comments::SCOPE_STAFF === $scope ? self::seat_names( $item ) : array(),

				// #103. What this waits on, what waits on it, and which of the
				// first are not going to move on their own.
				'dependencies'  => self::dependency_view( $item ),

				/*
				 * #172. What the client has been told about this item, and how
				 * each telling ended up. Here rather than on a route of its own
				 * because it is a fact about the item, and putting it here means
				 * it is scoped by the item's own boundary rather than by a
				 * second copy of that reasoning.
				 *
				 * One entry per qualifying event, however many times the event
				 * was noticed — which is the whole of what this list is for.
				 */
				'notifications' => Notifications::for_subject( (string) $item['id'] ),

				// #681. Which repo this task goes in, and its issue once it has one.
				'github'        => Comments::SCOPE_STAFF === $scope ? self::github_view( $item ) : null,
			)
		);
	}

	/**
	 * What the repo picker needs: whether GitHub is connected, the task's issue
	 * or where making it has got to, the site's linked repos, the account's own,
	 * and which of those are linked to another site.
	 *
	 * GitHub being down never fails the item: the list falls back to the repos
	 * linked to the site.
	 *
	 * @param array<string, mixed> $item The item.
	 * @return array<string, mixed>
	 */
	private static function github_view( array $item ): array {
		$connected = GitHubSettings::connected();
		$link      = GitHubLinks::for_item( (string) $item['id'] );
		$site_id   = (string) $item['client_site_id'];
		$linked    = GitHubRepos::all();
		$site      = array_keys( array_filter( $linked, static fn( string $id ): bool => $id === $site_id ) );
		$repos     = $connected ? GitHubClient::known_repos() : array();
		$repos     = null === $repos ? $site : $repos;
		$job       = null === $link ? GitHubJobs::status( GitHubOutbound::CREATE_ISSUE, (string) $item['id'] ) : '';

		sort( $site );

		// A repo linked to another client's site is still offered, but named
		// with that site, so nobody files one client's work under another's.
		$elsewhere = array();

		foreach ( $repos as $repo ) {
			if ( isset( $linked[ $repo ] ) && $linked[ $repo ] !== $site_id ) {
				$elsewhere[ $repo ] = GitHubRepos::site_name( $linked[ $repo ] );
			}
		}

		return array(
			'connected'        => $connected,
			'link'             => null === $link
				? null
				: array(
					'repo'   => (string) $link['repo'],
					'number' => (int) $link['issue_number'],
					'url'    => GitHubLinks::url( $link ),
				),
			// Where making the issue has got to, while there is none.
			'issue'            => GitHubJobs::FAILED === $job
				? 'failed'
				: ( in_array( $job, array( GitHubJobs::PENDING, GitHubJobs::RUNNING ), true ) ? 'waiting' : null ),
			'site_repos'       => $site,
			'repos'            => $repos,
			'linked_elsewhere' => (object) $elsewhere,
		);
	}

	/**
	 * An item's history, as this reader may see it.
	 *
	 * The client entries (#390) name a client and site in words, and a task
	 * moved between clients carries the old one's name in them. Only our own
	 * people read those; anybody else gets the history without them, so a
	 * client never learns another client's name from a task that came to them.
	 *
	 * @param array<string, mixed> $item  The item.
	 * @param string               $scope Scope::current() for the reader.
	 * @return array<int, array<string, mixed>>
	 */
	private static function history_for( array $item, string $scope ): array {
		$history = Events::for_item( (string) $item['id'] );

		if ( Comments::SCOPE_STAFF === $scope ) {
			return $history;
		}

		return array_values(
			array_filter(
				$history,
				static fn( array $entry ): bool => ! in_array( (string) $entry['action'], array( Events::CLIENT_CONFIRMED, Events::CLIENT_MOVED ), true )
			)
		);
	}

	/**
	 * Person id to display name, for every filled seat on an item (#393),
	 * whatever the person's status.
	 *
	 * @param array<string, mixed> $item The item.
	 * @return array<string, string>
	 */
	private static function seat_names( array $item ): array {
		$names = array();
		$ids   = array_map( static fn( string $field ): string => (string) ( $item[ $field ] ?? '' ), PersonReach::SEATS );

		// A recurring task's people are named the same way (#462).
		foreach ( array_merge( $ids, array_map( 'strval', (array) ( $item['assignees'] ?? array() ) ) ) as $id ) {
			if ( '' === $id || isset( $names[ $id ] ) ) {
				continue;
			}

			$person = Users::get( $id );

			if ( null !== $person ) {
				$names[ $id ] = (string) $person['display_name'];
			}
		}

		return $names;
	}

	/**
	 * What one item waits on, what waits on it, and what that adds up to (#103).
	 *
	 * @param array<string, mixed> $item The item.
	 * @return array<string, mixed>
	 */
	private static function dependency_view( array $item ): array {
		$upstream   = self::items_for( Dependencies::for_item( (string) $item['id'] ), 'depends_on_id' );
		$downstream = self::items_for( Dependencies::waiting_on( (string) $item['id'] ), 'item_id' );

		return array(
			'upstream'   => $upstream,
			'downstream' => $downstream,
			'summary'    => Dependencies::summarise( $upstream ),
		);
	}

	/**
	 * The items a set of dependency rows point at.
	 *
	 * Only the parts a screen shows. A dependency panel wants a title and
	 * whether the thing is moving, not another whole work item each — and
	 * returning the whole record would quietly make the panel a second place
	 * that renders an item.
	 *
	 * @param array<int, array<string, mixed>> $rows The dependency rows.
	 * @param string                           $key  Which end to resolve.
	 * @return array<int, array<string, mixed>>
	 */
	private static function items_for( array $rows, string $key ): array {
		$items = array();

		foreach ( $rows as $row ) {
			$item = Items::get( (string) $row[ $key ] );

			if ( null === $item ) {
				continue;
			}

			$items[] = array(
				'dependency_id'    => (string) $row['id'],
				'id'               => (string) $item['id'],
				'title'            => (string) $item['title'],
				'stage'            => (string) $item['stage'],
				'terminal_outcome' => (string) $item['terminal_outcome'],
				'planned_start'    => (string) $item['planned_start'],
				'planned_due'      => (string) $item['planned_due'],
			);
		}

		return $items;
	}

	/**
	 * Adds an image to an item (2026-09-19): the file in the request goes
	 * into the media library, and the item lists it. Kept out of the public
	 * media list and stored under a name nobody can guess, as documents are
	 * (#598).
	 *
	 * @param WP_REST_Request $request Request, with a file called `image`.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function add_image( WP_REST_Request $request ) {
		$item = Items::get( (string) $request['item_id'] );

		if ( null === $item ) {
			return Boundary::absent( 'work_item' );
		}

		$refused = self::permit( Capabilities::EDIT_DEFINITION, $item );

		if ( null !== $refused ) {
			return $refused;
		}

		$files = $request->get_file_params();

		if ( empty( $files['image'] ) ) {
			return Errors::rest( 'no_image', __( 'Choose an image to add.', 'blueworx-forge' ), 400 );
		}

		if ( count( (array) $item['images'] ) >= Fields::LINK_ROWS ) {
			return Errors::rest( 'too_many_images', __( 'An item holds at most ten images.', 'blueworx-forge' ), 400 );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$attachment_id = media_handle_upload(
			'image',
			0,
			array( 'post_status' => 'private' ),
			array(
				'test_form'                => false,
				'mimes'                    => array(
					'jpg|jpeg' => 'image/jpeg',
					'png'      => 'image/png',
					'gif'      => 'image/gif',
					'webp'     => 'image/webp',
				),
				'unique_filename_callback' => static function ( $dir, $name, $ext ) {
					unset( $dir, $name );
					return bin2hex( random_bytes( 12 ) ) . $ext;
				},
			)
		);

		if ( is_wp_error( $attachment_id ) ) {
			return Errors::rest( 'upload_failed', $attachment_id->get_error_message(), 400 );
		}

		$images   = (array) $item['images'];
		$images[] = array(
			'id'   => (int) $attachment_id,
			'url'  => (string) wp_get_attachment_url( (int) $attachment_id ),
			'name' => sanitize_text_field( wp_basename( (string) ( $files['image']['name'] ?? '' ) ) ),
		);

		$updated = Items::set_images( (string) $item['id'], $images );

		return rest_ensure_response(
			array(
				'ok'   => true,
				'item' => null === $updated ? $item : $updated,
			)
		);
	}

	/**
	 * Takes an image off an item, and out of the media library.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function remove_image( WP_REST_Request $request ) {
		$item = Items::get( (string) $request['item_id'] );

		if ( null === $item ) {
			return Boundary::absent( 'work_item' );
		}

		$refused = self::permit( Capabilities::EDIT_DEFINITION, $item );

		if ( null !== $refused ) {
			return $refused;
		}

		$gone = (int) $request['attachment_id'];
		$kept = array();

		foreach ( (array) $item['images'] as $image ) {
			if ( (int) $image['id'] === $gone ) {
				wp_delete_attachment( $gone, true );
				continue;
			}

			$kept[] = $image;
		}

		$updated = Items::set_images( (string) $item['id'], $kept );

		return rest_ensure_response(
			array(
				'ok'   => true,
				'item' => null === $updated ? $item : $updated,
			)
		);
	}

	/**
	 * The document types a task accepts, and only these: WordPress's own
	 * types for PDFs, Office documents and plain text. No web pages, no
	 * scripts, no archives, no SVG.
	 *
	 * @return array<string, string> Extension to MIME type.
	 */
	public static function document_mimes(): array {
		return array(
			'pdf'  => 'application/pdf',
			'doc'  => 'application/msword',
			'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			'xls'  => 'application/vnd.ms-excel',
			'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
			'ppt'  => 'application/vnd.ms-powerpoint',
			'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
			'odt'  => 'application/vnd.oasis.opendocument.text',
			'ods'  => 'application/vnd.oasis.opendocument.spreadsheet',
			'odp'  => 'application/vnd.oasis.opendocument.presentation',
			'rtf'  => 'application/rtf',
			'txt'  => 'text/plain',
			'csv'  => 'text/csv',
		);
	}

	/**
	 * Adds a document to an item (#569): the file goes into the media
	 * library, and the item lists it. The type is judged by WordPress from
	 * the file's extension and contents, never from what the browser said.
	 *
	 * @param WP_REST_Request $request Request, with a file called `document`.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function add_document( WP_REST_Request $request ) {
		$item = Items::get( (string) $request['item_id'] );

		if ( null === $item ) {
			return Boundary::absent( 'work_item' );
		}

		$refused = self::permit( Capabilities::EDIT_DEFINITION, $item );

		if ( null !== $refused ) {
			return $refused;
		}

		$files = $request->get_file_params();

		if ( empty( $files['document'] ) ) {
			// A file past the host's post_max_size arrives as nothing at all.
			if ( empty( $files ) && (int) $request->get_header( 'content_length' ) > 0 ) {
				return Errors::rest( 'document_too_big', __( 'A document can be at most 15 MB.', 'blueworx-forge' ), 400 );
			}

			return Errors::rest( 'no_document', __( 'Choose a document to add.', 'blueworx-forge' ), 400 );
		}

		if ( count( (array) $item['documents'] ) >= Fields::LINK_ROWS ) {
			return Errors::rest( 'too_many_documents', __( 'An item holds at most ten documents.', 'blueworx-forge' ), 400 );
		}

		if ( (int) ( $files['document']['size'] ?? 0 ) > 15 * MB_IN_BYTES ) {
			return Errors::rest( 'document_too_big', __( 'A document can be at most 15 MB.', 'blueworx-forge' ), 400 );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$attachment_id = media_handle_upload(
			'document',
			0,
			array( 'post_status' => 'private' ),
			array(
				'test_form'                => false,
				'mimes'                    => self::document_mimes(),
				// The stored name is random, so the file's address cannot be guessed
				// from what it was called. The original name is kept for display.
				'unique_filename_callback' => static function ( $dir, $name, $ext ) {
					unset( $dir, $name );
					return bin2hex( random_bytes( 12 ) ) . $ext;
				},
			)
		);

		if ( is_wp_error( $attachment_id ) ) {
			return Errors::rest( 'upload_failed', $attachment_id->get_error_message(), 400 );
		}

		// Read again just before writing, so a document added a moment ago by
		// someone else is kept rather than overwritten.
		$fresh = Items::get( (string) $item['id'] );

		if ( null === $fresh || count( (array) $fresh['documents'] ) >= Fields::LINK_ROWS ) {
			wp_delete_attachment( (int) $attachment_id, true );

			return Errors::rest( 'too_many_documents', __( 'An item holds at most ten documents.', 'blueworx-forge' ), 400 );
		}

		$documents   = (array) $fresh['documents'];
		$documents[] = array(
			'id'   => (int) $attachment_id,
			'url'  => (string) wp_get_attachment_url( (int) $attachment_id ),
			'name' => sanitize_text_field( wp_basename( (string) ( $files['document']['name'] ?? '' ) ) ),
		);

		$updated = Items::set_documents( (string) $item['id'], $documents );

		if ( null === $updated ) {
			wp_delete_attachment( (int) $attachment_id, true );

			return Errors::rest( 'upload_failed', __( 'That document could not be saved.', 'blueworx-forge' ), 500 );
		}

		return rest_ensure_response(
			array(
				'ok'   => true,
				'item' => $updated,
			)
		);
	}

	/**
	 * Takes a document off an item, and out of the media library. Only a
	 * document the item itself lists can be removed this way.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function remove_document( WP_REST_Request $request ) {
		$item = Items::get( (string) $request['item_id'] );

		if ( null === $item ) {
			return Boundary::absent( 'work_item' );
		}

		$refused = self::permit( Capabilities::EDIT_DEFINITION, $item );

		if ( null !== $refused ) {
			return $refused;
		}

		$gone = (int) $request['attachment_id'];
		$kept = array();

		foreach ( (array) $item['documents'] as $document ) {
			if ( (int) $document['id'] === $gone ) {
				wp_delete_attachment( $gone, true );
				continue;
			}

			$kept[] = $document;
		}

		$updated = Items::set_documents( (string) $item['id'], $kept );

		return rest_ensure_response(
			array(
				'ok'   => true,
				'item' => null === $updated ? $item : $updated,
			)
		);
	}

	/**
	 * Makes one item wait on another (#103).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function add_dependency( WP_REST_Request $request ) {
		$item = Items::get( (string) $request['item_id'] );

		if ( null === $item ) {
			return Boundary::absent( 'work_item' );
		}

		// Changing what work waits on is planning, not definition: it moves
		// dates, and a client cannot move our dates.
		$refused = self::permit( Capabilities::EDIT_PLANNING, $item );

		if ( null !== $refused ) {
			return $refused;
		}

		$body     = (array) $request->get_json_params();
		$upstream = Items::get( (string) ( $body['depends_on_id'] ?? $request->get_param( 'depends_on_id' ) ) );

		/*
		 * Work on another site gets the same answer as work that does not exist.
		 * Saying "that is real but elsewhere" would confirm which ids are live on
		 * a site the caller has nothing to do with, and the dependency itself is
		 * the thing ARCH-3 forbids — an item waiting on another tenant's work is
		 * reachable from two tenants at once.
		 */
		if ( null === $upstream || (string) $upstream['client_site_id'] !== (string) $item['client_site_id'] ) {
			return Boundary::absent( 'work_item' );
		}

		$refusal = Dependencies::refuse(
			(string) $item['id'],
			(string) $upstream['id'],
			Dependencies::chain_on_site( (string) $item['client_site_id'] )
		);

		if ( null !== $refusal ) {
			return Errors::rest(
				'invalid_dependency',
				Dependencies::SELF === $refusal
					? __( 'Work cannot wait on itself.', 'blueworx-forge' )
					: __( 'That would leave the two waiting on each other, and neither could ever start.', 'blueworx-forge' ),
				400,
				array( 'refused_because' => $refusal )
			);
		}

		$added = Dependencies::add(
			(string) $item['id'],
			(string) $upstream['id'],
			(string) $item['client_site_id'],
			get_current_user_id()
		);

		if ( null === $added ) {
			// The unique index refuses a repeat. Saying the same thing twice is
			// not two dependencies, and it is not an error worth a 500 either.
			return Errors::rest(
				'duplicate_dependency',
				__( 'That work already waits on this.', 'blueworx-forge' ),
				409
			);
		}

		self::record_dependency( $item, $upstream, Events::DEPENDENCY_ADDED );

		return rest_ensure_response(
			array(
				'ok'           => true,
				'dependency'   => $added,
				'dependencies' => self::dependency_view( $item ),
			)
		);
	}

	/**
	 * Stops one item waiting on another (#103).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function remove_dependency( WP_REST_Request $request ) {
		$item = Items::get( (string) $request['item_id'] );

		if ( null === $item ) {
			return Boundary::absent( 'work_item' );
		}

		$refused = self::permit( Capabilities::EDIT_PLANNING, $item );

		if ( null !== $refused ) {
			return $refused;
		}

		$dependency = Dependencies::get( (string) $request['dependency_id'] );

		// A dependency belonging to another item is not this item's to remove,
		// and answering "no such dependency" is both true and all the caller
		// needs to know.
		if ( null === $dependency || (string) $dependency['item_id'] !== (string) $item['id'] ) {
			return Errors::rest( 'unknown_dependency', __( 'There is no such dependency.', 'blueworx-forge' ), 404 );
		}

		if ( ! Dependencies::remove( (string) $dependency['id'] ) ) {
			return Errors::rest( 'write_failed', __( 'That could not be removed.', 'blueworx-forge' ), 500 );
		}

		self::record_dependency( $item, Items::get( (string) $dependency['depends_on_id'] ), Events::DEPENDENCY_REMOVED );

		return rest_ensure_response(
			array(
				'ok'           => true,
				'dependencies' => self::dependency_view( $item ),
			)
		);
	}

	/**
	 * Writes the changelog entry a dependency change leaves behind.
	 *
	 * The row can be removed; this cannot. What survives a dependency being
	 * deleted is the record that it was there and that somebody took it away,
	 * which is the part anybody asks about afterwards.
	 *
	 * @param array<string, mixed>      $item     The item that waits.
	 * @param array<string, mixed>|null $upstream The item it waited for.
	 * @param string                    $action   Added or removed.
	 */
	private static function record_dependency( array $item, ?array $upstream, string $action ): void {
		Events::append(
			array(
				'item_id'          => (string) $item['id'],
				'client_site_id'   => (string) $item['client_site_id'],
				'action'           => $action,
				'field'            => 'dependencies',
				'new_value'        => null === $upstream ? '' : (string) $upstream['title'],
				'detail'           => null === $upstream ? '' : (string) $upstream['id'],
				'source_interface' => Capabilities::STUDIO,
				'cycle'            => (int) $item['cycle'],
				'attempt'          => (int) $item['review_attempt'],
				'actor'            => get_current_user_id(),
			)
		);
	}

	/**
	 * Records one gate requirement as satisfied (#105).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function record_gate( WP_REST_Request $request ) {
		$item = Items::get( (string) $request['item_id'] );

		if ( null === $item ) {
			return Boundary::absent( 'work_item' );
		}

		// D-18. Marking a gate requirement is a workflow act, so it is under the
		// lock with the rest of them.
		$refused = self::permit( Capabilities::COMPLETE_GATE, $item );

		if ( null !== $refused ) {
			return $refused;
		}

		$body        = (array) $request->get_json_params();
		$requirement = (string) ( $body['requirement'] ?? $request->get_param( 'requirement' ) );

		$rule = Gates::requirement( $requirement );

		if ( null === $rule ) {
			return Errors::rest( 'unknown_requirement', __( 'There is no such gate requirement.', 'blueworx-forge' ), 400 );
		}

		$not_theirs = self::not_their_seat( $item, (string) ( $rule['who'] ?? Gates::ANY ) );

		if ( null !== $not_theirs ) {
			return $not_theirs;
		}

		/*
		 * #736. A design approval is for the design in front of the reviewer
		 * now. It is refused unless the task is in Design Review, and, when the
		 * screen says which version it showed, unless that is still the version
		 * of the task: a tab left open from before the design was sent back for
		 * changes cannot approve the revised one.
		 */
		if ( 'G-DESIGN-REVIEW' === Gates::gate_of( $requirement ) ) {
			if ( 'design-review' !== (string) $item['stage'] ) {
				return Errors::rest( 'not_in_design_review', __( 'The design can only be approved while the task is in Design Review.', 'blueworx-forge' ), Errors::STATUS_CONFLICT );
			}

			// Always asked for: an approval that does not say which version of the
			// task it was made against could be about a design since replaced.
			$sent  = $request->get_param( Versioning::PARAM ) ?? ( $body[ Versioning::PARAM ] ?? null );
			$stale = Versioning::check( null === $sent ? null : (int) $sent, (int) $item['record_version'], $item );

			if ( null !== $stale ) {
				return $stale;
			}
		}

		$record = GateRecords::complete(
			array(
				'item_id'        => (string) $item['id'],
				'client_site_id' => (string) $item['client_site_id'],
				'requirement'    => $requirement,
				'value'          => (string) ( $body['value'] ?? '' ),
				'evidence'       => (string) ( $body['evidence'] ?? '' ),
				'cycle'          => (int) $item['cycle'],
				'attempt'        => (int) $item['review_attempt'],
				'actor'          => get_current_user_id(),
			)
		);

		if ( null === $record ) {
			/*
			 * Three refusals share this answer, and all three are the same
			 * failure from the caller's side: nobody signed it, the evidence a
			 * requirement demands was not supplied, or the write failed.
			 */
			return Errors::rest(
				'gate_record_refused',
				__( 'That could not be recorded. A completion needs a signed-in person, and a requirement that asks for evidence needs evidence.', 'blueworx-forge' ),
				400
			);
		}

		$refreshed = Items::get( (string) $item['id'] );

		/*
		 * #736. Checked again now it is written: if the task was sent back
		 * between the check above and the write, the approval is for a design
		 * that has been replaced, so it is taken back out and refused. A return
		 * that lands after this retires the record itself.
		 */
		if ( 'G-DESIGN-REVIEW' === Gates::gate_of( $requirement ) && ( null === $refreshed || 'design-review' !== (string) $refreshed['stage'] || (int) $refreshed['record_version'] !== (int) $item['record_version'] ) ) {
			// If it cannot be taken back it would still count, so that is a failure, not a refusal.
			if ( ! GateRecords::withdraw( (string) $record['id'] ) ) {
				return Errors::rest( 'gate_record_withdraw_failed', __( 'That could not be recorded.', 'blueworx-forge' ), 500 );
			}

			return Errors::rest( 'stale_write', __( 'This record changed since you loaded it. Your change was not saved.', 'blueworx-forge' ), Errors::STATUS_CONFLICT );
		}

		return rest_ensure_response(
			array(
				'ok'      => true,
				'record'  => $record,
				'records' => GateRecords::current_for( null === $refreshed ? $item : $refreshed ),
			)
		);
	}

	/**
	 * Whether the signed-in person may answer a requirement that belongs to a
	 * seat (2026-09-19). The approvals are the reviewer's, the done marks at
	 * In Development the person doing the work's, the release answers the
	 * deliverer's. An administrator may act for anyone; somebody with no
	 * Forge person behind them is refused, because a seat is a person.
	 *
	 * @param array<string, mixed> $item The item.
	 * @param string               $who  Gates::PU, REV, DEL or ANY.
	 * @return \WP_Error|null Null when they may.
	 */
	private static function not_their_seat( array $item, string $who ) {
		if ( Gates::ANY === $who || Permissions::manage() ) {
			return null;
		}

		$me      = Users::by_wp_user( get_current_user_id() );
		$me      = null === $me ? '' : (string) $me['id'];
		$holders = array();
		$label   = '';

		switch ( $who ) {
			// #689. Where the agent holds the seat, its deliverer answers for it.
			case Gates::PU:
				$holders = array( Agents::stand_in( $item, 'primary_user_id', Agents::ids() ) );
				$label   = __( 'That is for the person doing the work.', 'blueworx-forge' );
				break;
			case Gates::REV:
				$holders = array( Agents::stand_in( $item, 'reviewer_id', Agents::ids() ), (string) $item['reviewer_substitute_id'] );
				$label   = __( 'That is for the reviewer.', 'blueworx-forge' );
				break;
			case Gates::DEL:
				$holders = array( (string) $item['deliverer_id'], (string) $item['deliverer_substitute_id'] );
				$label   = __( 'That is for the person delivering it.', 'blueworx-forge' );
				break;
			default:
				return null;
		}

		if ( '' !== $me && in_array( $me, $holders, true ) ) {
			return null;
		}

		return Errors::rest( 'not_your_seat', $label, 403 );
	}

	/**
	 * Creates an item, at Future Idea.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function create( WP_REST_Request $request ) {
		$body = (array) $request->get_json_params();
		$site = ClientSites::get( (string) ( $body['client_site_id'] ?? '' ) );

		if ( null === $site ) {
			return Boundary::absent( 'client_site' );
		}

		if ( 'active' !== (string) $site['status'] ) {
			return Errors::rest(
				'inactive_client_site',
				__( 'That site is closed; reactivate it before adding work.', 'blueworx-forge' ),
				409
			);
		}

		/*
		 * The route asks only for a signed-in person since #92, so the real
		 * question is asked here. Reaching a site is not permission to add work
		 * to it: a client viewer reads their own site and creates nothing on it.
		 */
		$refused = Access::refuse_unless( Capabilities::CREATE_WORK_ITEM, (string) $site['client_id'] );

		if ( null !== $refused ) {
			return $refused;
		}

		$key       = (string) $request->get_header( Idempotency::HEADER );
		$operation = self::CREATE_OPERATION . ':' . $site['id'];

		// Scoped per site, for the reason #88 fixed the hard way: two sites
		// reusing one retry key must never answer each other's replays.
		if ( '' !== $key ) {
			if ( ! Idempotency::is_valid_key( $key ) ) {
				return Errors::rest( 'invalid_idempotency_key', __( 'That retry key cannot be used.', 'blueworx-forge' ), 400 );
			}

			$replay = Idempotency::replay( $operation, $key );

			if ( null !== $replay ) {
				return rest_ensure_response( $replay );
			}
		}

		// Never from the caller: whether the self-review rule is waived is a fact
		// about the person's grants (AUTH-3), not a field they may send.
		$body['self_review_permitted'] = ! empty( Access::context( (string) $site['client_id'] )['principal'] );

		// #681. Which repo work belongs in is the studio's to say, so it is
		// dropped, not refused, when a person without that permission sends it.
		if ( ! Access::allows( Capabilities::EDIT_PLANNING, (string) $site['client_id'] ) ) {
			unset( $body['github_repo'] );
		}

		$checked = Validate::item( $body, false );
		$errors  = array_merge(
			$checked['errors'],
			Validate::dates_in_order( $checked['values'] ),
			// #393. Nobody goes in a seat who cannot open this client's work.
			PersonReach::seat_refusals( $checked['values'], (string) $site['client_id'], (string) $site['id'] ),
			// #689. The agent never delivers, and needs somebody who does.
			Agents::seat_refusals( $checked['values'], Agents::ids(), ! empty( $body['self_review_permitted'] ) ),
			self::repo_refusal( $checked['values'], array() )
		);

		if ( array() !== $errors ) {
			return Errors::rest(
				'invalid_work_item',
				__( 'That work could not be saved.', 'blueworx-forge' ),
				400,
				array( 'fields' => $errors )
			);
		}

		$parent_error = self::parent_error( (string) $checked['values']['parent_id'], (string) $checked['values']['level'], $site['id'], '', (string) $checked['values']['work_type'] );

		if ( null !== $parent_error ) {
			return $parent_error;
		}

		$review_error = self::review_fix_error( $checked['values'] );

		if ( null !== $review_error ) {
			return $review_error;
		}

		$item = Items::create( $site['id'], (string) $site['client_id'], $checked['values'], get_current_user_id() );

		if ( null === $item ) {
			return Errors::rest( 'write_failed', __( 'That work could not be saved.', 'blueworx-forge' ), 500 );
		}

		Transition::record_creation( $item, get_current_user_id() );

		// Anyone given a seat on the new work hears about it in Slack (PR 5).
		Notify::assigned( array(), $item );

		// #681. Work added with its repo already chosen asks for its issue too.
		self::queue_issue( array( 'github_repo' => '' ), $item );

		$response = array(
			'ok'   => true,
			'item' => $item,
		);

		if ( '' !== $key ) {
			Idempotency::remember( $operation, $key, $response );
		}

		return rest_ensure_response( $response );
	}

	/**
	 * Edits an item's fields. Never its stage.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function update( WP_REST_Request $request ) {
		global $wpdb;

		$item = Items::get( (string) $request['item_id'] );

		if ( null === $item ) {
			return Boundary::absent( 'work_item' );
		}

		$sent  = $request->get_param( Versioning::PARAM );
		$stale = Versioning::check( null === $sent ? null : (int) $sent, $item['record_version'], $item );

		if ( null !== $stale ) {
			return $stale;
		}

		$body = self::body( $request, (string) $item['client_id'], $item );

		// #681. Somebody who may not choose the repo is refused before the name
		// is looked at, so the answer never says which repos the account has.
		if ( array_key_exists( 'github_repo', $body ) ) {
			$refused = self::permit_edit( $item, array( 'github_repo' => '' ) );

			if ( null !== $refused ) {
				return $refused;
			}
		}

		$checked = Validate::item( $body, true );

		if ( array() !== $checked['errors'] ) {
			return Errors::rest(
				'invalid_work_item',
				__( 'That change could not be saved.', 'blueworx-forge' ),
				400,
				array( 'fields' => $checked['errors'] )
			);
		}

		$refused = self::permit_edit( $item, $checked['values'] );

		if ( null !== $refused ) {
			return $refused;
		}

		// #681. A task with a GitHub issue stays in that issue's repo.
		if ( isset( $checked['values']['github_repo'] ) ) {
			$link = GitHubLinks::for_item( (string) $item['id'] );

			if ( null !== $link && (string) $link['repo'] !== (string) $checked['values']['github_repo'] ) {
				return Errors::rest(
					'github_repo_locked',
					__( 'This task already has a GitHub issue, so its repo can\'t change. Move the issue in GitHub if it needs to go elsewhere.', 'blueworx-forge' ),
					409
				);
			}
		}

		// #391. Settled here as well as on the write, so the history shows the
		// review hours going to 0.
		$checked['values'] = ClientReviewer::settle( $checked['values'], $item );

		/*
		 * #393. The seats this edit changes, and only those. The panel sends
		 * every seat on every save, so a seat somebody has since lost access to
		 * would otherwise block a save that only renamed the work; the picker
		 * flags that seat instead.
		 */
		$unsaveable = array_merge(
			Validate::dates_in_order( array_merge( $item, $checked['values'] ) ),
			PersonReach::seat_refusals(
				PersonReach::changed_seats( $checked['values'], $item ),
				(string) $item['client_id'],
				(string) $item['client_site_id']
			),
			// #689. Judged on the task as it would be, and only when this edit
			// moves a seat, so a rename is never refused over who is seated.
			array() === PersonReach::changed_seats( $checked['values'], $item ) ? array() : Agents::seat_refusals( array_merge( $item, $checked['values'] ), Agents::ids(), ! empty( $body['self_review_permitted'] ) ),
			self::repo_refusal( $checked['values'], $item )
		);

		// #642. A paying client's work is not made free without a reason.
		if ( WorkHours::free_needs_reason( $item, $checked['values'], self::support_state( $item ), self::change_context( $request )['reason'] ) ) {
			$unsaveable['commercial_class'] = __( 'This client has a support package. Say why this work is free.', 'blueworx-forge' );
		}

		if ( array() !== $unsaveable ) {
			return Errors::rest(
				'invalid_work_item',
				__( 'That change could not be saved.', 'blueworx-forge' ),
				400,
				array( 'fields' => $unsaveable )
			);
		}

		$hierarchy_error = self::hierarchy_error( $item, $checked['values'] );

		if ( null !== $hierarchy_error ) {
			return $hierarchy_error;
		}

		/*
		 * #149. The planned hours are what the ledger reserves, so an edit that
		 * changes them moves hours — and has to move them in the same
		 * transaction as the edit, exactly as a stage change does. Outside it,
		 * an item saying twenty hours and a ledger holding thirteen is a
		 * disagreement nothing afterwards would notice.
		 */
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- transaction control, not a read.
		$wpdb->query( 'START TRANSACTION' );

		$updated = Items::update( $item['id'], $checked['values'], (int) $sent );

		if ( null === $updated ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- transaction control, not a read.
			$wpdb->query( 'ROLLBACK' );

			$current = Items::get( $item['id'] );

			$mismatch = Versioning::check(
				(int) $sent,
				null === $current ? 0 : $current['record_version'],
				null === $current ? array() : $current
			);

			if ( null !== $mismatch ) {
				return $mismatch;
			}

			return Errors::rest( 'write_failed', __( 'That change could not be saved.', 'blueworx-forge' ), 500 );
		}

		/*
		 * #99. One entry per field that actually changed, written from the
		 * values as they were before the update — which is why $item is used
		 * rather than re-reading, and why this happens after the write rather
		 * than before it. Recording a change that then failed would be worse
		 * than recording none.
		 */
		foreach ( Changelog::for_edit( $item, $checked['values'], self::change_context( $request ) ) as $entry ) {
			Events::append( $entry );
		}

		if ( ! WorkLedger::refund( $item, $updated, get_current_user_id() ) || ! WorkLedger::reconcile( $updated, get_current_user_id() ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- transaction control, not a read.
			$wpdb->query( 'ROLLBACK' );

			return Errors::rest(
				'hours_not_available',
				__( 'That change needs more support hours than the site has left.', 'blueworx-forge' ),
				409,
				array( 'balance' => Ledger::balance( (string) $item['client_site_id'] ) )
			);
		}

		// #391. The client made reviewer while already in review is asked now.
		if ( ! ClientReviewer::is( $item ) ) {
			Transition::request_client_review( $updated );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- transaction control, not a read.
		$wpdb->query( 'COMMIT' );

		// After the commit, not inside it: a Slack that is slow must not hold
		// a database transaction open, and a Slack that is down must not
		// undo a save.
		Notify::assigned( $item, $updated );

		self::queue_issue( $item, $updated );

		return rest_ensure_response(
			array(
				'ok'   => true,
				'item' => $updated,
			)
		);
	}

	/**
	 * #681. A repo chosen for work that has no issue yet asks for one. It is
	 * made after the answer has gone, so a slow or broken GitHub never stops
	 * the save; and it is one job per item, made once, however often the
	 * repo is saved.
	 *
	 * @param array<string, mixed> $before The item before the save.
	 * @param array<string, mixed> $after  The item as saved.
	 */
	private static function queue_issue( array $before, array $after ): void {
		$repo = (string) ( $after['github_repo'] ?? '' );

		if ( (string) ( $before['github_repo'] ?? '' ) === $repo || '' === $repo || RepoChoice::NONE === $repo ) {
			return;
		}

		// The repo goes with the job, so a change made while a try is running
		// is noticed and the job runs again.
		if ( null === GitHubLinks::for_item( (string) $after['id'] ) ) {
			GitHubJobs::queue( GitHubOutbound::CREATE_ISSUE, (string) $after['id'], array( 'repo' => $repo ), true );
		}
	}

	/**
	 * #681. A repo being saved that isn't one of the connected account's.
	 *
	 * @param array<string, mixed> $values The values the save would write.
	 * @param array<string, mixed> $item   The item as stored; empty for new work.
	 * @return array<string, string> The field error, or nothing.
	 */
	private static function repo_refusal( array $values, array $item ): array {
		if ( ! array_key_exists( 'github_repo', $values ) ) {
			return array();
		}

		$error = RepoChoice::refusal( (string) $values['github_repo'], (string) ( $item['github_repo'] ?? '' ) );

		return null === $error ? array() : array( 'github_repo' => $error );
	}

	/**
	 * The item's client's support state today (#642).
	 *
	 * @param array<string, mixed> $item The item.
	 * @return string
	 */
	private static function support_state( array $item ): string {
		return (string) Assignments::entitlement_on( (string) $item['client_site_id'], gmdate( 'Y-m-d', bwx_forge_now() ) )['state'];
	}

	/**
	 * Who made a change, from where, and why, for the changelog.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	private static function change_context( WP_REST_Request $request ): array {
		$body = (array) $request->get_json_params();

		return array(
			'actor'            => get_current_user_id(),

			/*
			 * This controller serves the studio application. When the client
			 * workspace gets an edit route of its own it passes its own value
			 * here rather than this being inferred from anything — an interface
			 * that works out which interface it is gets it wrong the first time
			 * one calls the other.
			 */
			'source_interface' => Capabilities::STUDIO,
			'reason'           => (string) ( $body['reason'] ?? '' ),
		);
	}

	/**
	 * Confirms the task is on the right client (#390): what G-FUTURE-IDEA-7
	 * waits for. A deliberate step, because picking a client in the add-work
	 * form is not a check that it was the right one.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function confirm_client( WP_REST_Request $request ) {
		$ready = self::ready( $request, Capabilities::EDIT_PLANNING );

		if ( ! is_array( $ready ) ) {
			return $ready;
		}

		$item = $ready['item'];

		// Confirming twice says nothing new, and records nothing new.
		if ( (int) $item['client_confirmed_at'] > 0 ) {
			return rest_ensure_response(
				array(
					'ok'   => true,
					'item' => $item,
				)
			);
		}

		global $wpdb;

		// The stamp and its history entry stand or fall together.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- transaction control, not a read.
		$wpdb->query( 'START TRANSACTION' );

		$confirmed = Items::confirm_client( (string) $item['id'], get_current_user_id(), $ready['version'] );

		if ( null === $confirmed ) {
			self::rollback();

			return self::write_refused( (string) $item['id'], $ready['version'] );
		}

		if ( ! self::record_client( $confirmed, Events::CLIENT_CONFIRMED, self::client_label( $confirmed ) ) ) {
			self::rollback();

			return Errors::rest( 'write_failed', __( 'The client could not be confirmed, so nothing was changed. Try again.', 'blueworx-forge' ), 500 );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- transaction control, not a read.
		$wpdb->query( 'COMMIT' );

		return rest_ensure_response(
			array(
				'ok'   => true,
				'item' => $confirmed,
			)
		);
	}

	/**
	 * Records the client's review decision on their behalf (#391), for when
	 * the client answers by email or on a call. The Primary administrator
	 * only, and the history says who recorded it.
	 *
	 * @param WP_REST_Request $request Request, with decision and note.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function client_review( WP_REST_Request $request ) {
		$ready = self::ready( $request, Capabilities::OVERRIDE );

		if ( ! is_array( $ready ) ) {
			return $ready;
		}

		$body = (array) $request->get_json_params();
		$me   = wp_get_current_user();

		return self::answer(
			Transition::client_review(
				$ready['item'],
				(string) ( $body['decision'] ?? '' ),
				(string) ( $body['note'] ?? '' ),
				$me instanceof \WP_User ? (string) $me->display_name : '',
				get_current_user_id()
			)
		);
	}

	/**
	 * Moves a task to another client's site (#390).
	 *
	 * Refused once work has started, since its hours are counted against the
	 * client from In Development; and for work linked to other work, or that
	 * the client is already part of, for the reasons Work\ClientMove gives.
	 * The caller has to be able to edit the task where it is and to add work
	 * where it is going. A site they do not reach gets the same answer as one
	 * that does not exist.
	 *
	 * Anybody in a seat who cannot work on the new client is taken off, and
	 * the answer names them. Planned hours held on the old client are released
	 * there and held on the new one, in the same transaction as the move.
	 *
	 * @param WP_REST_Request $request Request, with client_site_id.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function move_client( WP_REST_Request $request ) {
		global $wpdb;

		$ready = self::ready( $request, Capabilities::EDIT_PLANNING );

		if ( ! is_array( $ready ) ) {
			return $ready;
		}

		$item = $ready['item'];
		$body = (array) $request->get_json_params();
		$site = ClientSites::get( (string) ( $body['client_site_id'] ?? $request->get_param( 'client_site_id' ) ) );

		if ( null === $site || ! Reach::reaches_site( Boundary::current(), (string) $site['client_id'], (string) $site['id'] ) ) {
			return Boundary::absent( 'client_site' );
		}

		if ( (string) $site['id'] === (string) $item['client_site_id'] ) {
			return Errors::rest( 'same_client_site', __( 'The task is already on that client.', 'blueworx-forge' ), 400 );
		}

		if ( 'active' !== (string) $site['status'] ) {
			return Errors::rest( 'inactive_client_site', __( 'That site is closed; reactivate it before adding work.', 'blueworx-forge' ), 409 );
		}

		$refused = Access::refuse_unless( Capabilities::CREATE_WORK_ITEM, (string) $site['client_id'] );

		if ( null !== $refused ) {
			return $refused;
		}

		// What the item alone rules out, and hours already used, are asked
		// before anything is written.
		$refusal = ClientMove::fixed( $item )
			?? ClientMove::hours_used( WorkHours::position( Ledger::for_source( WorkHours::SOURCE, (string) $item['id'] ) )['used'] );

		if ( null !== $refusal ) {
			return Errors::rest( $refusal['code'], $refusal['message'], 409 );
		}

		$seats = array();

		foreach ( PersonReach::SEATS as $field ) {
			$seats[ $field ] = (string) $item[ $field ];
		}

		/*
		 * Deliberate: anybody in a seat who cannot work on the new client is
		 * taken off rather than the move being refused. Only they are taken
		 * off, the answer names them, and so does the history entry — an
		 * empty seat is seen and filled, where somebody left in one could
		 * never open the work they hold.
		 */
		$kept   = PersonReach::drop_unreached( $seats, (string) $site['client_id'], (string) $site['id'] );
		$before = self::client_label( $item );
		$actor  = get_current_user_id();

		$taken_off = array();

		foreach ( ClientMove::taken_off( $seats, $kept ) as $person_id ) {
			$person      = Users::get( $person_id );
			$taken_off[] = array(
				'id'   => $person_id,
				'name' => null === $person ? '' : (string) $person['display_name'],
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- transaction control, not a read.
		$wpdb->query( 'START TRANSACTION' );

		// The links are read inside the transaction, so they are the ones the
		// move is made against.
		$refusal = ClientMove::refusal( $item, self::linked( $item ), self::requested( $item ), self::client_seen( $item ) );

		if ( null !== $refusal ) {
			self::rollback();

			return Errors::rest( $refusal['code'], $refusal['message'], 409 );
		}

		$moved = Items::move_client( (string) $item['id'], (string) $site['id'], (string) $site['client_id'], $kept, $actor, $ready['version'] );

		if ( null === $moved ) {
			self::rollback();

			return self::write_refused( (string) $item['id'], $ready['version'] );
		}

		if ( false === $moved ) {
			self::rollback();

			return self::move_failed();
		}

		if ( ! self::move_hours( $item, $moved, $actor ) ) {
			self::rollback();

			return Errors::rest(
				'hours_not_available',
				__( 'The new client does not have enough support hours left for this task.', 'blueworx-forge' ),
				409,
				array( 'balance' => Ledger::balance( (string) $site['id'] ) )
			);
		}

		$names    = array_map( static fn( array $person ): string => '' === $person['name'] ? __( 'Somebody', 'blueworx-forge' ) : $person['name'], $taken_off );
		$recorded = self::record_client(
			$moved,
			Events::CLIENT_MOVED,
			sprintf(
				/* translators: 1: the client and site it was on, 2: the client and site it is on now. */
				__( 'Moved from %1$s to %2$s', 'blueworx-forge' ),
				$before,
				self::client_label( $moved )
			),
			array() === $names ? '' : sprintf(
				/* translators: %s: the names of the people taken off the task. */
				__( 'Taken off: %s', 'blueworx-forge' ),
				implode( ', ', $names )
			)
		);

		if ( ! $recorded ) {
			self::rollback();

			return self::move_failed();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- transaction control, not a read.
		$wpdb->query( 'COMMIT' );

		return rest_ensure_response(
			array(
				'ok'        => true,
				'item'      => $moved,
				'taken_off' => $taken_off,
			)
		);
	}

	/**
	 * Undoes everything a move has written so far.
	 */
	private static function rollback(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- transaction control, not a read.
		$wpdb->query( 'ROLLBACK' );
	}

	/**
	 * The answer when a write inside a move failed and it was all undone.
	 *
	 * @return \WP_Error
	 */
	private static function move_failed() {
		return Errors::rest(
			'move_failed',
			__( 'The task could not be moved, so nothing was changed. Try again.', 'blueworx-forge' ),
			500
		);
	}

	/**
	 * Moves the hours a task holds from its old client to its new one.
	 *
	 * Only planned hours can be held before work starts, and the ledger is
	 * never rewritten: the old client gets a release, and the new one's
	 * reservation is the ordinary reconciliation of the item where it now is.
	 * Hours already used were refused before the move began.
	 *
	 * @param array<string, mixed> $before The item on its old client.
	 * @param array<string, mixed> $after  The item on its new client.
	 * @param int                  $actor  Who moved it.
	 * @return bool False when an entry was refused, and the move must not stand.
	 */
	private static function move_hours( array $before, array $after, int $actor ): bool {
		$position = WorkHours::position( Ledger::for_source( WorkHours::SOURCE, (string) $before['id'] ) );

		if ( $position['reserved'] > 0 ) {
			$released = Ledger::append(
				array(
					'client_site_id' => (string) $before['client_site_id'],
					'event_type'     => Entries::WORK_RELEASE,
					'hours'          => $position['reserved'],
					'source_type'    => WorkHours::SOURCE,
					'source_id'      => (string) $before['id'],
					'actor'          => $actor,
					'reason'         => __( 'Moved to another client.', 'blueworx-forge' ),
				)
			);

			if ( null === $released ) {
				return false;
			}
		}

		return WorkLedger::reconcile( $after, $actor );
	}

	/**
	 * Whether a task has a parent, children or dependencies either way.
	 *
	 * @param array<string, mixed> $item The item.
	 * @return bool
	 */
	private static function linked( array $item ): bool {
		$id = (string) $item['id'];

		return '' !== (string) $item['parent_id']
			|| array() !== Items::children( $id )
			|| array() !== Dependencies::for_item( $id )
			|| array() !== Dependencies::waiting_on( $id );
	}

	/**
	 * Whether a client's request was turned into this task.
	 *
	 * @param array<string, mixed> $item The item.
	 * @return bool
	 */
	private static function requested( array $item ): bool {
		foreach ( Submissions::for_site( (string) $item['client_site_id'] ) as $submission ) {
			if ( (string) ( $submission['converted_item_id'] ?? '' ) === (string) $item['id'] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the task has comments the client can see, or wrote.
	 *
	 * @param array<string, mixed> $item The item.
	 * @return bool
	 */
	private static function client_seen( array $item ): bool {
		foreach ( Comments::for_item( (string) $item['id'], Comments::SCOPE_STAFF ) as $comment ) {
			if ( Comments::CLIENT === (string) $comment['visibility'] || '' !== (string) ( $comment['author_site'] ?? '' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * "Client · site", for a person reading the history.
	 *
	 * @param array<string, mixed> $item The item.
	 * @return string
	 */
	private static function client_label( array $item ): string {
		$client = Clients::get( (string) $item['client_id'] );
		$site   = ClientSites::get( (string) $item['client_site_id'] );

		return trim( ( null === $client ? '' : (string) $client['display_name'] ) . ' · ' . ( null === $site ? '' : (string) $site['name'] ), ' ·' );
	}

	/**
	 * Writes the history entry for a client confirmed or moved.
	 *
	 * @param array<string, mixed> $item   The item as it now stands.
	 * @param string               $action Events::CLIENT_CONFIRMED or CLIENT_MOVED.
	 * @param string               $reason What a person reads.
	 * @param string               $detail Who was taken off, on a move.
	 * @return bool Whether it was written.
	 */
	private static function record_client( array $item, string $action, string $reason, string $detail = '' ): bool {
		return Events::append(
			array(
				'item_id'          => (string) $item['id'],
				'client_site_id'   => (string) $item['client_site_id'],
				'action'           => $action,
				'field'            => 'client_site_id',
				'new_value'        => (string) $item['client_site_id'],
				'reason'           => $reason,
				'detail'           => $detail,
				'source_interface' => Capabilities::STUDIO,
				'cycle'            => (int) $item['cycle'],
				'attempt'          => (int) $item['review_attempt'],
				'actor'            => get_current_user_id(),
			)
		);
	}

	/**
	 * The answer to a versioned write that changed nothing: the version moved
	 * on under it, or the write failed.
	 *
	 * @param string $id   Item id.
	 * @param int    $sent Version the write was made against.
	 * @return \WP_Error|WP_REST_Response
	 */
	private static function write_refused( string $id, int $sent ) {
		$current  = Items::get( $id );
		$mismatch = Versioning::check( $sent, null === $current ? 0 : $current['record_version'], null === $current ? array() : $current );

		if ( null !== $mismatch ) {
			return $mismatch;
		}

		return Errors::rest( 'write_failed', __( 'That change could not be saved.', 'blueworx-forge' ), 500 );
	}

	/**
	 * Moves an item to the next stage.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function transition( WP_REST_Request $request ) {
		$item = Items::get( (string) $request['item_id'] );

		if ( null === $item ) {
			return Boundary::absent( 'work_item' );
		}

		$sent  = $request->get_param( Versioning::PARAM );
		$stale = Versioning::check( null === $sent ? null : (int) $sent, $item['record_version'], $item );

		if ( null !== $stale ) {
			return $stale;
		}

		$to = (string) $request->get_param( 'to' );

		/*
		 * Which capability this particular move needs, decided by the workflow
		 * rather than here: nine of the eleven forward moves want ordinary
		 * permission to move work, and two want the person the item names
		 * (#112).
		 */
		$capability = Transitions::capability_for( (string) $item['stage'], $to );
		$refused    = self::permit( $capability, $item );

		if ( null !== $refused ) {
			return $refused;
		}

		$reason = trim( (string) $request->get_param( 'capacity_reason' ) );

		/*
		 * Over-booking somebody is not a decision everybody who may move work
		 * gets to make. CAP-4 puts it with the studio administrators, as WF-5
		 * does — so the reason is refused here rather than quietly ignored,
		 * which would leave somebody believing they had made a decision that
		 * never happened.
		 */
		if ( '' !== $reason ) {
			$refused = self::permit( Capabilities::OVERRIDE, $item );

			if ( null !== $refused ) {
				return $refused;
			}
		}

		$context = Access::context( (string) $item['client_id'], $item );

		return self::answer(
			Transition::move(
				$item,
				$to,
				(int) $sent,
				get_current_user_id(),
				empty( $context['acting_as_substitute'] ) ? '' : Events::VIA_SUBSTITUTE,
				$reason
			)
		);
	}

	/**
	 * Reopens finished work as a new cycle (#113).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function reopen( WP_REST_Request $request ) {
		$ready = self::ready( $request, Capabilities::REOPEN );

		if ( ! is_array( $ready ) ) {
			return $ready;
		}

		$body = (array) $request->get_json_params();

		return self::answer(
			Transition::reopen(
				$ready['item'],
				(string) ( $body['to'] ?? '' ),
				(string) ( $body['reason'] ?? '' ),
				$ready['version'],
				get_current_user_id()
			)
		);
	}

	/**
	 * The WF-5 override (#114).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function override( WP_REST_Request $request ) {
		$ready = self::ready( $request, Capabilities::OVERRIDE );

		if ( ! is_array( $ready ) ) {
			return $ready;
		}

		$body = (array) $request->get_json_params();

		return self::answer(
			Transition::override(
				$ready['item'],
				(string) ( $body['to'] ?? '' ),
				(string) ( $body['reason'] ?? '' ),
				$ready['version'],
				get_current_user_id()
			)
		);
	}

	/**
	 * Sends an item back to a stage it has occupied (#108).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function send_back( WP_REST_Request $request ) {
		$ready = self::ready( $request, Capabilities::RETURN_ITEM );

		if ( ! is_array( $ready ) ) {
			return $ready;
		}

		$body = (array) $request->get_json_params();

		return self::answer(
			Transition::send_back(
				$ready['item'],
				(string) ( $body['to'] ?? '' ),
				(string) ( $body['reason'] ?? '' ),
				(string) ( $body['feedback'] ?? '' ),
				$ready['version'],
				get_current_user_id()
			)
		);
	}

	/**
	 * One assignee's tick on a recurring task (2026-09-18).
	 *
	 * A person ticks their own; an administrator may tick for anyone by
	 * naming them. When everyone assigned has ticked, the task is placed at
	 * Completed — a chore has no review and no delivery, and "everyone did
	 * it" is the whole of what done means for it.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function tick( WP_REST_Request $request ) {
		$item = Items::get( (string) $request['item_id'] );

		if ( null === $item ) {
			return Boundary::absent( 'work_item' );
		}

		$refused = self::permit( Capabilities::VIEW_WORK, $item );

		if ( null !== $refused ) {
			return $refused;
		}

		if ( array() === (array) $item['assignees'] ) {
			return Errors::rest( 'not_a_chore', __( 'Only a recurring task with people assigned is ticked off.', 'blueworx-forge' ), 409 );
		}

		if ( Outcomes::is_closed( $item ) ) {
			return Errors::rest( 'already_closed', __( 'That task has already ended.', 'blueworx-forge' ), 409 );
		}

		$body = (array) $request->get_json_params();
		$me   = Users::by_wp_user( get_current_user_id() );
		$who  = (string) ( $body['user_id'] ?? '' );

		if ( '' === $who || ! Permissions::manage() ) {
			$who = null === $me ? '' : (string) $me['id'];
		}

		if ( ! in_array( $who, (array) $item['assignees'], true ) ) {
			return Errors::rest( 'not_assigned', __( 'Only somebody assigned to this task ticks it off.', 'blueworx-forge' ), 403 );
		}

		// A recurring task carries no checklist (#382): one tick finishes
		// that person's copy, whatever an existing copy's checklist says.
		$ticked = Items::tick( (string) $item['id'], $who, ! empty( $body['done'] ) );

		if ( null === $ticked ) {
			return Errors::rest( 'write_failed', __( 'That could not be recorded.', 'blueworx-forge' ), 500 );
		}

		$everyone = array() === array_diff( (array) $ticked['assignees'], array_keys( (array) $ticked['ticks'] ) );

		// A check-in has nothing to review or release (2026-09-19): once
		// everyone has ticked it, it is done and out.
		if ( $everyone && Stages::RELEASED !== (string) $ticked['stage'] ) {
			$placed = Transition::place( $ticked, Stages::RELEASED, get_current_user_id(), __( 'Everyone ticked it off.', 'blueworx-forge' ) );

			if ( is_array( $placed ) ) {
				$ticked = $placed;
			}
		}

		return rest_ensure_response(
			array(
				'ok'   => true,
				'item' => $ticked,
			)
		);
	}

	/**
	 * Blocks an item, storing where it came from (#109).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function block( WP_REST_Request $request ) {
		$ready = self::ready( $request, Capabilities::BLOCK_ITEM );

		if ( ! is_array( $ready ) ) {
			return $ready;
		}

		$body = (array) $request->get_json_params();

		/*
		 * The Block form picks (2026-09-18): the blocker and the dependency
		 * may be one of the site's items and the owner one of our people or
		 * the client. What is stored is the label — the title, the name — so
		 * the record reads the same whether it was picked or typed.
		 */
		$reason     = self::item_label( (string) ( $body['reason'] ?? '' ), $ready['item'] );
		$dependency = self::item_label( (string) ( $body['dependency'] ?? '' ), $ready['item'] );

		if ( null === $reason || null === $dependency ) {
			return Boundary::absent( 'work_item' );
		}

		return self::answer(
			Transition::block(
				$ready['item'],
				array(
					'reason'          => $reason,
					'owner'           => self::person_label( (string) ( $body['owner'] ?? '' ) ),
					'owner_is_client' => 'client' === (string) ( $body['owner'] ?? '' ),
					'dependency'      => $dependency,
					'target_date'     => (string) ( $body['target_date'] ?? '' ),
				),
				$ready['version'],
				get_current_user_id()
			)
		);
	}

	/**
	 * A picked item's title, or the text as typed.
	 *
	 * An item on another site gets the same answer as one that does not
	 * exist, for the reason add_dependency() gives.
	 *
	 * @param string               $value An item id, or words.
	 * @param array<string, mixed> $item  The item being blocked.
	 * @return string|null Null when the id names nothing this item may see.
	 */
	private static function item_label( string $value, array $item ): ?string {
		if ( 0 !== strpos( $value, Items::PREFIX . '_' ) ) {
			return $value;
		}

		$picked = Items::get( $value );

		if ( null === $picked || (string) $picked['client_site_id'] !== (string) $item['client_site_id'] ) {
			return null;
		}

		return (string) $picked['title'];
	}

	/**
	 * A picked person's name, "The client", or the text as typed.
	 *
	 * @param string $value A person id, 'client', or words.
	 * @return string
	 */
	private static function person_label( string $value ): string {
		if ( 'client' === $value ) {
			return 'The client';
		}

		if ( 0 !== strpos( $value, Users::PREFIX . '_' ) ) {
			return $value;
		}

		$person = Users::get( $value );

		return null === $person ? $value : (string) $person['display_name'];
	}

	/**
	 * Returns a blocked item to exactly the stage it left (#109).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function unblock( WP_REST_Request $request ) {
		$ready = self::ready( $request, Capabilities::BLOCK_ITEM );

		if ( ! is_array( $ready ) ) {
			return $ready;
		}

		$body = (array) $request->get_json_params();

		return self::answer(
			Transition::unblock( $ready['item'], (string) ( $body['resolution'] ?? '' ), $ready['version'], get_current_user_id() )
		);
	}

	/**
	 * Ends an item at one of the WF-2 outcomes (#111).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function outcome( WP_REST_Request $request ) {
		$ready = self::ready( $request, Capabilities::RECORD_OUTCOME );

		if ( ! is_array( $ready ) ) {
			return $ready;
		}

		$body = (array) $request->get_json_params();

		return self::answer(
			Transition::end(
				$ready['item'],
				(string) ( $body['outcome'] ?? '' ),
				array(
					'reason'       => (string) ( $body['reason'] ?? '' ),
					'duplicate_of' => (string) ( $body['duplicate_of'] ?? '' ),
				),
				$ready['version'],
				get_current_user_id()
			)
		);
	}

	/**
	 * Puts an ended item out of the default views (#111).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function archive( WP_REST_Request $request ) {
		$ready = self::ready( $request, Capabilities::RECORD_OUTCOME );

		if ( ! is_array( $ready ) ) {
			return $ready;
		}

		return self::answer( Transition::archive( $ready['item'], $ready['version'], get_current_user_id() ) );
	}

	/**
	 * Brings an archived project or release back (#590).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function restore( WP_REST_Request $request ) {
		$ready = self::ready( $request, Capabilities::RECORD_OUTCOME );

		if ( ! is_array( $ready ) ) {
			return $ready;
		}

		return self::answer( Transition::restore( $ready['item'], $ready['version'], get_current_user_id() ) );
	}

	/**
	 * Deletes an archived project or release, keeping what was under it (#590).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function delete_archived( WP_REST_Request $request ) {
		// Deleting for good stays with administrators, as it is for all work.
		if ( ! Permissions::manage() ) {
			return Errors::rest( 'forbidden', __( 'Only an administrator can delete this.', 'blueworx-forge' ), 403 );
		}

		$ready = self::ready( $request, Capabilities::RECORD_OUTCOME );

		if ( ! is_array( $ready ) ) {
			return $ready;
		}

		$refused = self::refuse_unless_archived_group( $ready['item'] );

		if ( null !== $refused ) {
			return $refused;
		}

		$kept = count( Items::children( (string) $ready['item']['id'] ) );

		if ( ! Items::delete_keeping_children( (string) $ready['item']['id'], get_current_user_id() ) ) {
			return Errors::rest( 'write_failed', __( 'That could not be deleted.', 'blueworx-forge' ), 500 );
		}

		return rest_ensure_response(
			array(
				'ok'      => true,
				'deleted' => 1,
				'kept'    => $kept,
			)
		);
	}

	/**
	 * Why a project or release cannot be deleted yet, or null when it can (#590).
	 *
	 * @param array<string, mixed> $item The item, as read.
	 * @return \WP_Error|null
	 */
	private static function refuse_unless_archived_group( array $item ) {
		if ( ! in_array( (string) $item['level'], array( Levels::PROJECT, Levels::MILESTONE ), true ) ) {
			return Errors::rest( 'not_a_project', __( 'Only a project or a release is deleted this way.', 'blueworx-forge' ), 409 );
		}

		if ( empty( $item['archived'] ) ) {
			return Errors::rest( 'not_archived', __( 'Archive it first. Only an archived project or release can be deleted.', 'blueworx-forge' ), 409 );
		}

		return null;
	}

	/**
	 * The item and the version every move route needs, or the refusal that
	 * stops it: no such item, or a write against a version that has moved on.
	 *
	 * @param WP_REST_Request $request    Request.
	 * @param string          $capability What the caller is about to exercise.
	 * @return array{item: array<string, mixed>, version: int}|\WP_Error|WP_REST_Response
	 */
	private static function ready( WP_REST_Request $request, string $capability ) {
		$item = Items::get( (string) $request['item_id'] );

		if ( null === $item ) {
			return Boundary::absent( 'work_item' );
		}

		$sent  = $request->get_param( Versioning::PARAM );
		$stale = Versioning::check( null === $sent ? null : (int) $sent, $item['record_version'], $item );

		if ( null !== $stale ) {
			return $stale;
		}

		$refused = self::permit( $capability, $item );

		if ( null !== $refused ) {
			return $refused;
		}

		return array(
			'item'    => $item,
			'version' => (int) $sent,
		);
	}

	/**
	 * A history entry with the name of whoever did it, for the panel's pill.
	 *
	 * @param array<string, mixed> $entry One event.
	 * @return array<string, mixed>
	 */
	private static function with_actor_name( array $entry ): array {
		$actor = (int) ( $entry['actor'] ?? 0 );
		$user  = $actor > 0 ? get_userdata( $actor ) : false;

		$entry['actor_name'] = $user ? (string) $user->display_name : '';

		return $entry;
	}

	/**
	 * Asks the permission layer, and refuses in the shape every route answers
	 * with.
	 *
	 * Every workflow mutation goes through here, which is what makes the client
	 * transition lock a lock rather than a habit (#115): there is no route that
	 * moves work without asking, so there is no route a client role can reach
	 * by finding the one that forgot.
	 *
	 * @param string               $capability What is being exercised.
	 * @param array<string, mixed> $item       The item it is being exercised on.
	 * @return \WP_Error|null Null when it is allowed.
	 */
	private static function permit( string $capability, array $item ) {
		return Access::refuse_unless( $capability, (string) $item['client_id'], $item );
	}

	/**
	 * The request body, with the facts a caller does not get to assert.
	 *
	 * `self_review_permitted` decides whether the Reviewer may be the same
	 * person as the Primary User (AUTH-3). That is a fact about the person's
	 * grants, not a field — so it is stripped from whatever arrived and set from
	 * the permission layer. A caller that could send it could waive the rule by
	 * saying it did not apply.
	 *
	 * @param WP_REST_Request           $request Request.
	 * @param string                    $client_id The client these records belong to.
	 * @param array<string, mixed>|null $item      The item, where there is one.
	 * @return array<string, mixed>
	 */
	private static function body( WP_REST_Request $request, string $client_id, ?array $item = null ): array {
		$body = (array) $request->get_json_params();

		unset( $body['self_review_permitted'] );

		$context = Access::context( $client_id, $item );

		$body['self_review_permitted'] = ! empty( $context['principal'] );

		return $body;
	}

	/**
	 * Which capability an edit needs, decided by which fields it touches.
	 *
	 * An edit is not one permission. The definition is a client's to write while
	 * the item is still being documented (AUTH-2); the seats and the dates are
	 * ours; the commercial classification is the Primary administrator's alone.
	 * Asking one question for all three would give whoever may write a title the
	 * ability to reclassify what a client is charged (D-20, D-21).
	 *
	 * @param array<string, mixed> $item   The item being edited.
	 * @param array<string, mixed> $values The values the edit would write.
	 * @return \WP_Error|null Null when every field in the edit is permitted.
	 */
	private static function permit_edit( array $item, array $values ) {
		$groups = array(
			Capabilities::EDIT_COMMERCIAL     => Fields::COMMERCIAL,
			Capabilities::EDIT_ACCOUNTABILITY => Fields::ACCOUNTABILITY,
			Capabilities::EDIT_PLANNING       => array_merge( Fields::PLANNING, Fields::GITHUB ),
			Capabilities::EDIT_DEFINITION     => Fields::DEFINITION,
		);

		// The substitute seats are the Primary administrator's to assign, and
		// nobody else's — an assignment anybody could make is not a control.
		$groups[ Capabilities::GRANT_CAPABILITY ] = Fields::SUBSTITUTES;

		foreach ( $groups as $capability => $fields ) {
			if ( array() === array_intersect( array_keys( $values ), $fields ) ) {
				continue;
			}

			$refused = Access::refuse_unless(
				$capability,
				(string) $item['client_id'],
				$item,
				array(
					// AUTH-2. A client writes the definition while the item is
					// still in Documentation Period, and comments afterwards.
					'before_documentation_ends' => Stages::position( (string) $item['stage'] )
						<= Stages::position( 'documentation-period' ),
				)
			);

			if ( null !== $refused ) {
				return $refused;
			}
		}

		return null;
	}

	/**
	 * The one answer shape every move route gives.
	 *
	 * A gate failure is separated out here rather than in each route: it is not
	 * an error in the WP_Error sense — the request was well-formed and allowed,
	 * the item simply is not ready — and it has its own documented body.
	 *
	 * @param array<string, mixed>|\WP_Error $moved What the transition service said.
	 * @return WP_REST_Response|\WP_Error
	 */
	private static function answer( $moved ) {
		if ( is_wp_error( $moved ) ) {
			if ( Transition::GATE_FAILURE === $moved->get_error_code() ) {
				return Errors::from_gate_failure( $moved );
			}

			return $moved;
		}

		return rest_ensure_response(
			array(
				'ok'        => true,
				'item'      => $moved,
				'available' => Transitions::next_from( $moved['stage'], $moved['work_type'], Transitions::designed( $moved ) ),
				'returns'   => Returns::targets( $moved ),
				'outcomes'  => Outcomes::available_for( $moved ),
			)
		);
	}

	/**
	 * #562. Re-checks where an item sits when an edit moves it or reshapes it.
	 *
	 * A new parent is checked as it always was. A changed level or work type is
	 * checked against the parent it already has, and against the work beneath
	 * it, so a feature cannot be renamed a project under its own release, and
	 * a feature with sub-features cannot become a bug. Rows nobody touches are
	 * left as they are.
	 *
	 * @param array<string, mixed> $item   The item as stored.
	 * @param array<string, mixed> $values The validated edit.
	 * @return \WP_Error|null Null when there is nothing to refuse.
	 */
	private static function hierarchy_error( array $item, array $values ) {
		$parent_sent = array_key_exists( 'parent_id', $values );
		$level       = (string) ( $values['level'] ?? $item['level'] );
		$type        = Types::for_level( $level, (string) ( $values['work_type'] ?? $item['work_type'] ) );
		$reshaped    = $level !== (string) $item['level'] || $type !== (string) $item['work_type'];

		if ( ! $parent_sent && ! $reshaped ) {
			return null;
		}

		$parent_id = $parent_sent ? (string) $values['parent_id'] : (string) $item['parent_id'];
		$error     = self::parent_error( $parent_id, $level, (string) $item['client_site_id'], (string) $item['id'], $type );

		if ( null !== $error || ! $reshaped ) {
			return $error;
		}

		foreach ( Items::children( (string) $item['id'] ) as $child ) {
			if ( Levels::may_hold( $level, $type, (string) $child['level'], (string) $child['work_type'] ) ) {
				continue;
			}

			if ( Types::is_leaf( $type ) ) {
				return Errors::rest( 'invalid_work_type', __( "Bugs, tasks and feedback can't have work beneath them.", 'blueworx-forge' ), 400 );
			}

			return Errors::rest(
				'invalid_level',
				__( 'Work beneath this has to stay a lower level than it.', 'blueworx-forge' ),
				400,
				array(
					'level'       => $level,
					'child_level' => $child['level'],
				)
			);
		}

		return null;
	}

	/**
	 * #564. Refuses a review fix raised anywhere but a release that is in
	 * review, or that is not a bug or feedback. The parent itself has already
	 * been checked by parent_error(), so it exists and sits on this site.
	 *
	 * @param array<string, mixed> $values The validated new item.
	 * @return \WP_Error|null Null when there is nothing to refuse.
	 */
	private static function review_fix_error( array $values ) {
		$review_of = (string) ( $values['review_of'] ?? '' );

		if ( '' === $review_of ) {
			return null;
		}

		$parent = $review_of === (string) $values['parent_id'] ? Items::get( $review_of ) : null;

		$allowed = null !== $parent
			&& Levels::MILESTONE === (string) $parent['level']
			&& 'in-review' === (string) $parent['stage']
			&& in_array( (string) $values['work_type'], array( Types::BUG, Types::FEEDBACK ), true );

		if ( $allowed ) {
			return null;
		}

		return Errors::rest( 'invalid_review_fix', __( "Only bugs and feedback can be raised in a release's review, while it is in review.", 'blueworx-forge' ), 400 );
	}

	/**
	 * Refuses a parent that does not exist, sits on another site, is a bug,
	 * task or feedback item, sits beneath the child, or is not a higher level
	 * than the child.
	 *
	 * @param string $parent_id      The proposed parent, or '' for none.
	 * @param string $level          The child's level.
	 * @param string $client_site_id The site the child belongs to.
	 * @param string $child_id       The child's own id, when it has one.
	 * @param string $work_type      The child's work type.
	 * @return \WP_Error|null Null when there is nothing to refuse.
	 */
	private static function parent_error( string $parent_id, string $level, string $client_site_id, string $child_id = '', string $work_type = '' ) {
		if ( '' === $parent_id ) {
			return null;
		}

		if ( $parent_id === $child_id ) {
			return Errors::rest( 'invalid_parent', __( 'Work cannot be its own parent.', 'blueworx-forge' ), 400 );
		}

		$parent = Items::get( $parent_id );

		/*
		 * A parent on another site gets the same answer as a parent that does
		 * not exist. Saying "that exists but is not yours" would confirm which
		 * ids are real on sites the caller has nothing to do with — and the
		 * grant itself is the one ARCH-3 exists to prevent, since an item whose
		 * parent sits elsewhere is reachable from two tenants at once.
		 */
		if ( null === $parent || (string) $parent['client_site_id'] !== $client_site_id ) {
			return Errors::rest( 'unknown_parent', __( 'There is no such parent item.', 'blueworx-forge' ), 404 );
		}

		// #590. Nothing new goes under a project or release that is archived. An
		// item already there can still be edited without moving.
		if ( ! empty( $parent['archived'] ) ) {
			$child = '' === $child_id ? null : Items::get( $child_id );

			if ( null === $child || (string) $child['parent_id'] !== $parent_id ) {
				return Errors::rest( 'invalid_parent', __( 'That is archived. Restore it before adding work to it.', 'blueworx-forge' ), 409 );
			}
		}

		// #562. A bug, task or feedback item never holds work. #665: a project
		// or release always does, whatever type it was stored with.
		if ( Types::is_leaf( Types::for_level( (string) $parent['level'], (string) $parent['work_type'] ) ) ) {
			return Errors::rest( 'invalid_parent', __( "Bugs, tasks and feedback can't have work beneath them.", 'blueworx-forge' ), 400 );
		}

		/*
		 * #562. A bug, task or feedback item skips the level rule, so the rank
		 * no longer proves there is no loop on its own. Walking up from the
		 * parent does: the child must not be found above itself. Bounded, so a
		 * loop already in the data cannot hang the request.
		 */
		if ( '' !== $child_id ) {
			$above = $parent;

			for ( $hops = 0; null !== $above && '' !== (string) $above['parent_id'] && $hops < 64; $hops++ ) {
				if ( (string) $above['parent_id'] === $child_id ) {
					return Errors::rest( 'invalid_parent', __( 'Work cannot sit under work beneath it.', 'blueworx-forge' ), 400 );
				}

				$above = Items::get( (string) $above['parent_id'] );
			}
		}

		if ( ! Types::is_leaf( $work_type ) && ! Levels::may_parent( (string) $parent['level'], $level ) ) {
			return Errors::rest(
				'invalid_parent',
				__( 'A parent has to be a higher level than the work beneath it.', 'blueworx-forge' ),
				400,
				array(
					'parent_level' => $parent['level'],
					'level'        => $level,
				)
			);
		}

		return null;
	}
}
