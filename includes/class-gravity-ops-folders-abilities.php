<?php

use GravityOps\Core\SuiteCore\Abilities\AbilityGroup;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Gravity_Ops_Folders_Abilities
 *
 * What the Form Folders or the View Folders page does, for the REST API and AI assistants. Both pages work the same
 * way, so one instance serves the folders of forms and another those of Views.
 */
class Gravity_Ops_Folders_Abilities extends AbilityGroup {

	/**
	 * What the folders hold: "form" or "view".
	 *
	 * @var string
	 */
	private string $kind;

	/**
	 * Taxonomy that stores the folders.
	 *
	 * @var string
	 */
	private string $taxonomy;

	/**
	 * Returns the folders in the order of the page.
	 *
	 * @var callable
	 */
	private $folders;

	/**
	 * Sets which folders to work with.
	 *
	 * @param string   $kind     What the folders hold: "form" or "view".
	 * @param string   $taxonomy Taxonomy that stores the folders.
	 * @param callable $folders  Returns the folders in the order of the page.
	 */
	public function __construct( string $kind, string $taxonomy, callable $folders ) {
		$this->kind     = $kind;
		$this->taxonomy = $taxonomy;
		$this->folders  = $folders;
	}

	/**
	 * The ability namespace.
	 *
	 * @return string
	 */
	protected function prefix() {
		return 'f4g';
	}

	/**
	 * Same check as the folder page and its requests.
	 *
	 * @return bool
	 */
	public function can_use() {
		return 'form' === $this->kind ? GFCommon::current_user_can_any( 'gravityforms_edit_forms' ) : current_user_can( 'edit_gravityviews' );
	}

	/**
	 * Registers the abilities.
	 *
	 * @return void
	 */
	public function register() {
		$kind   = $this->kind;
		$name   = 'form' === $kind ? 'form' : 'View';
		$folder = [
			'id'    => [
				'type'        => 'integer',
				'description' => 'Folder ID.',
			],
			'name'  => [
				'type'        => 'string',
				'description' => 'Folder name.',
			],
			'count' => [
				'type'        => 'integer',
				'description' => "How many {$name}s are in it, including those in the trash.",
			],
		];
		$item   = $this->output(
			[
				'id'     => [
					'type'        => 'integer',
					'description' => "$name ID.",
				],
				'title'  => [
					'type'        => 'string',
					'description' => "$name title.",
				],
				'status' => [
					'type'        => 'string',
					'description' => 'form' === $kind ? 'active, inactive, trash, or deleted when only its place in the folder is left.' : 'WordPress status, such as publish, draft or trash.',
				],
			]
		);
		$id     = [
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => "Folder ID, from f4g/list-$kind-folders.",
		];
		$label  = [
			'type'        => 'string',
			'minLength'   => 1,
			'maxLength'   => 200,
			'description' => 'Folder name.',
		];

		$this->add(
			"list-$kind-folders",
			[
				'label'            => "List $name folders",
				'description'      => "Lists the folders that organize {$name}s in the admin, in the order of the folder page, with the {$name}s in each, and the {$name}s that are in no folder. Folders change nothing about how a $name works.",
				'execute_callback' => [ $this, 'list_folders' ],
				'output_schema'    => $this->output(
					[
						'folders'       => [
							'type'        => 'array',
							'description' => 'The folders.',
							'items'       => $this->output(
								$folder + [
									"{$kind}s" => [
										'type'        => 'array',
										'description' => "The {$name}s in it, in their order there.",
										'items'       => $item,
									],
								]
							),
						],
						'not_in_folder' => [
							'type'        => 'array',
							'description' => "{$name}s that are in no folder, without those in the trash.",
							'items'       => $item,
						],
					]
				),
			],
			$this->read_only()
		);

		$this->add(
			"create-$kind-folder",
			[
				'label'            => "Create a $name folder",
				'description'      => "Creates an empty folder for {$name}s. A name that is in use is refused.",
				'execute_callback' => [ $this, 'create_folder' ],
				'input_schema'     => $this->input( [ 'name' => $label ] ),
				'output_schema'    => $this->output( $folder ),
			],
			$this->writes( false, false )
		);

		$this->add(
			"rename-$kind-folder",
			[
				'label'            => "Rename a $name folder",
				'description'      => "Gives a folder for {$name}s another name. Its {$name}s stay in it. Returns the previous name.",
				'execute_callback' => [ $this, 'rename_folder' ],
				'input_schema'     => $this->input(
					[
						'folder_id' => $id,
						'name'      => $label,
					]
				),
				'output_schema'    => $this->output(
					$folder + [
						'previous_name' => [
							'type'        => 'string',
							'description' => 'The name before the change.',
						],
					]
				),
			],
			$this->writes( false, false )
		);

		$this->add(
			"move-{$kind}s-to-folder",
			[
				'label'            => "Move {$name}s to a folder",
				'description'      => "Puts {$name}s in a folder, or takes them out of theirs with folder_id 0. A $name is in one folder at most, so it leaves the one it is in. More than one $name needs a confirmation: the first call changes nothing and says what would move; call again with confirm: true and the confirmation from that result. Returns where each $name was, to undo it with.",
				'execute_callback' => [ $this, 'move_items' ],
				'input_schema'     => $this->input(
					[
						"{$kind}_ids" => [
							'type'        => 'array',
							'items'       => [
								'type'    => 'integer',
								'minimum' => 1,
							],
							'minItems'    => 1,
							'maxItems'    => 200,
							'uniqueItems' => true,
							'description' => "IDs of the {$name}s.",
						],
						'folder_id'   => [
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => "Folder ID, from f4g/list-$kind-folders, or 0 for no folder.",
						],
					] + $this->confirmation_properties( 'move them' ),
					[ "{$kind}_ids", 'folder_id' ]
				),
				'output_schema'    => $this->output(
					[
						'moved' => [
							'type'        => 'array',
							'description' => "The {$name}s that are, or would be, moved. Those that are there already are left out.",
							'items'       => $this->output(
								[
									'id'                  => [
										'type'        => 'integer',
										'description' => "$name ID.",
									],
									'previous_folder_ids' => [
										'type'        => 'array',
										'items'       => [ 'type' => 'integer' ],
										'description' => 'The folder it was in. Empty for none.',
									],
								]
							),
						],
					] + $this->confirmation_result_properties()
				),
			],
			$this->writes( false, false )
		);

		$this->add(
			"delete-$kind-folder",
			[
				'label'            => "Delete an empty $name folder",
				'description'      => "Deletes a folder for {$name}s. Only an empty one can be deleted, so no $name is touched. The first call changes nothing; call again with confirm: true and the confirmation from that result.",
				'execute_callback' => [ $this, 'delete_folder' ],
				'input_schema'     => $this->input( [ 'folder_id' => $id ] + $this->confirmation_properties( 'delete the folder' ), [ 'folder_id' ] ),
				'output_schema'    => $this->output( [ 'folder' => $this->output( $folder ) ] + $this->confirmation_result_properties() ),
			],
			$this->writes( true, false )
		);
	}

	/**
	 * Lists the folders and what is in them.
	 *
	 * @return array
	 */
	public function list_folders() {
		$items   = $this->items();
		$rest    = $items;
		$folders = [];
		foreach ( ( $this->folders )() as $folder ) {
			$ids = $this->ids_in( $folder->term_id );
			// The page saves an order for each folder. What is not in it comes last.
			$order = array_flip( array_map( 'intval', (array) get_term_meta( $folder->term_id, "go_f4g_{$this->kind}_order", true ) ) );
			usort( $ids, static fn( $a, $b ) => ( $order[ $a ] ?? PHP_INT_MAX ) <=> ( $order[ $b ] ?? PHP_INT_MAX ) );

			$folders[] = $this->describe( $folder ) + [
				"{$this->kind}s" => array_map(
					static fn( $id ) => $items[ $id ] ?? [
						'id'     => $id,
						'title'  => '',
						'status' => 'deleted',
					],
					$ids
				),
			];
			$rest      = array_diff_key( $rest, array_flip( $ids ) );
		}

		return [
			'folders'       => $folders,
			'not_in_folder' => array_values( array_filter( $rest, static fn( $item ) => 'trash' !== $item['status'] ) ),
		];
	}

	/**
	 * Creates a folder.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array|WP_Error
	 */
	public function create_folder( $input ) {
		$name = $this->name( $input );
		if ( is_wp_error( $name ) ) {
			return $name;
		}
		$created = wp_insert_term( wp_slash( $name ), $this->taxonomy );
		if ( is_wp_error( $created ) ) {
			return 'term_exists' === $created->get_error_code()
				? $this->error( 'There is a folder with this name already. Its ID is ' . (int) $created->get_error_data() . '.', 'f4g_exists', 409 )
				: $this->error( $created->get_error_message() );
		}

		return $this->describe( get_term( (int) $created['term_id'], $this->taxonomy ) );
	}

	/**
	 * Renames a folder.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array|WP_Error
	 */
	public function rename_folder( $input ) {
		$folder = $this->find( $this->id( $input, 'folder_id' ) );
		$name   = $this->name( $input );
		if ( is_wp_error( $folder ) || is_wp_error( $name ) ) {
			return is_wp_error( $folder ) ? $folder : $name;
		}
		$previous = $this->describe( $folder )['name'];
		$renamed  = wp_update_term( $folder->term_id, $this->taxonomy, [ 'name' => wp_slash( $name ) ] );

		return is_wp_error( $renamed ) ? $this->error( $renamed->get_error_message() ) : $this->describe( get_term( $folder->term_id, $this->taxonomy ) ) + [ 'previous_name' => $previous ];
	}

	/**
	 * Moves forms or Views, or says what would move.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array|WP_Error
	 */
	public function move_items( $input ) {
		$plan   = function () use ( $input ) {
			return $this->plan_move( $input );
		};
		$change = function ( $planned ) {
			$folder_ids = $planned['folder_id'] ? [ $planned['folder_id'] ] : [];
			foreach ( $planned['result']['moved'] as $item ) {
				$set = wp_set_object_terms( $item['id'], $folder_ids, $this->taxonomy );
				if ( is_wp_error( $set ) ) {
					return $this->error( "Stopped at ID {$item['id']}: " . $set->get_error_message() );
				}
			}

			return [ 'message' => count( $planned['result']['moved'] ) . ' moved.' ] + $planned['result'];
		};

		$ids = (array) ( ( (array) $input )[ "{$this->kind}_ids" ] ?? [] );
		if ( count( $ids ) > 1 || rest_sanitize_boolean( ( (array) $input )['dry_run'] ?? false ) || isset( ( (array) $input )['confirmation'] ) ) {
			return $this->confirmed_change( "move-{$this->kind}s-to-folder", $input, $plan, $change );
		}

		$planned = $plan();
		$result  = is_wp_error( $planned ) ? $planned : $change( $planned );

		return is_wp_error( $result ) ? $result : [ 'done' => true ] + $result;
	}

	/**
	 * Deletes an empty folder, or says that it would.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array|WP_Error
	 */
	public function delete_folder( $input ) {
		return $this->confirmed_change(
			"delete-{$this->kind}-folder",
			$input,
			function () use ( $input ) {
				$folder = $this->find( $this->id( $input, 'folder_id' ) );
				if ( is_wp_error( $folder ) ) {
					return $folder;
				}
				$folder = $this->describe( $folder );
				if ( $folder['count'] ) {
					return $this->error( "Only an empty folder can be deleted. This one has {$folder['count']} in it. Move them out first with f4g/move-{$this->kind}s-to-folder.", 'f4g_not_empty', 409 );
				}

				return [
					'state'  => $folder,
					'result' => [
						'message' => 'Nothing was changed. This would delete the folder. Pass confirm: true and this confirmation to do it.',
						'folder'  => $folder,
					],
				];
			},
			function ( $planned ) {
				$folder  = $planned['state'];
				$deleted = wp_delete_term( $folder['id'], $this->taxonomy );
				if ( true !== $deleted ) {
					return $this->error( is_wp_error( $deleted ) ? $deleted->get_error_message() : 'The folder could not be deleted.', '', 500 );
				}

				return [
					'message' => "Folder {$folder['id']} was deleted.",
					'folder'  => $folder,
				];
			},
			'folder ' . $this->id( $input, 'folder_id' )
		);
	}

	/**
	 * Checks a move and says what it would change.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array|WP_Error
	 */
	private function plan_move( $input ) {
		$input     = (array) $input;
		$folder_id = $this->id( $input, 'folder_id' );
		$folder    = $folder_id ? $this->find( $folder_id ) : null;
		if ( is_wp_error( $folder ) ) {
			return $folder;
		}

		$known   = $this->items();
		$moved   = [];
		$unknown = [];
		foreach ( array_map( 'absint', (array) $input[ "{$this->kind}_ids" ] ) as $id ) {
			// Read past the cache: the confirmation has to notice what another request moved.
			clean_object_term_cache( $id, 'form' === $this->kind ? 'gf_form' : 'gravityview' );
			$current = wp_get_object_terms( $id, $this->taxonomy, [ 'fields' => 'ids' ] );
			$current = is_wp_error( $current ) ? [] : array_map( 'intval', $current );
			// A form that was deleted for good can be left in a folder. It can only be taken out.
			if ( ! isset( $known[ $id ] ) && ( $folder_id || ! $current ) ) {
				$unknown[] = $id;
				continue;
			}
			if ( 'view' === $this->kind && ! current_user_can( 'edit_post', $id ) ) {
				return $this->refused( "You are not allowed to edit View $id." );
			}
			if ( ( $folder_id ? [ $folder_id ] : [] ) !== $current ) {
				$moved[] = [
					'id'                  => $id,
					'previous_folder_ids' => $current,
				];
			}
		}
		if ( $unknown ) {
			return $this->error( "There is no {$this->kind} with ID " . implode( ', ', $unknown ) . '. Nothing was changed.', 'f4g_not_found', 404 );
		}

		$target = $folder ? 'to the folder "' . $this->describe( $folder )['name'] . '"' : 'out of their folders';

		return [
			'folder_id' => $folder_id,
			'state'     => [ $folder_id, $moved ],
			'result'    => [
				'message' => 'Nothing was changed. This would move ' . count( $moved ) . " {$this->kind}(s) $target. Pass confirm: true and this confirmation to do it.",
				'moved'   => $moved,
			],
		];
	}

	/**
	 * All forms or Views, by ID.
	 *
	 * @return array<int,array{id: int, title: string, status: string}>
	 */
	private function items() {
		$items = [];
		if ( 'form' === $this->kind ) {
			foreach ( [ false, true ] as $trashed ) {
				foreach ( GFFormsModel::get_forms( null, 'title', 'ASC', $trashed ) as $form ) {
					$items[ (int) $form->id ] = [
						'id'     => (int) $form->id,
						'title'  => (string) $form->title,
						'status' => $trashed ? 'trash' : ( $form->is_active ? 'active' : 'inactive' ),
					];
				}
			}

			return $items;
		}

		$views = get_posts(
			[
				'post_type'   => 'gravityview',
				'numberposts' => -1,
				'post_status' => [ 'any', 'trash' ],
			]
		);
		foreach ( $views as $view ) {
			$items[ $view->ID ] = [
				'id'     => $view->ID,
				'title'  => $view->post_title,
				'status' => $view->post_status,
			];
		}

		return $items;
	}

	/**
	 * What is in a folder.
	 *
	 * @param int $folder_id Folder ID.
	 *
	 * @return int[]
	 */
	private function ids_in( $folder_id ) {
		$ids = get_objects_in_term( $folder_id, $this->taxonomy );

		return is_wp_error( $ids ) ? [] : array_map( 'intval', $ids );
	}

	/**
	 * Finds a folder.
	 *
	 * @param int $folder_id Folder ID.
	 *
	 * @return WP_Term|WP_Error
	 */
	private function find( $folder_id ) {
		$folder = $folder_id ? get_term( $folder_id, $this->taxonomy ) : null;

		return $folder instanceof WP_Term ? $folder : $this->error( "There is no such folder. f4g/list-{$this->kind}-folders lists them.", 'f4g_not_found', 404 );
	}

	/**
	 * Reads a folder name.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return string|WP_Error
	 */
	private function name( $input ) {
		$name = ( (array) $input )['name'] ?? '';
		$name = is_scalar( $name ) ? sanitize_text_field( (string) $name ) : '';

		return '' !== $name ? $name : $this->error( 'The folder needs a name.' );
	}

	/**
	 * Describes a folder.
	 *
	 * @param WP_Term $folder Folder.
	 *
	 * @return array
	 */
	private function describe( $folder ) {
		return [
			'id'    => (int) $folder->term_id,
			// WordPress stores term names with their special characters escaped.
			'name'  => wp_specialchars_decode( $folder->name, ENT_QUOTES ),
			'count' => count( $this->ids_in( $folder->term_id ) ),
		];
	}

	/**
	 * Input schema.
	 *
	 * @param array         $properties Properties.
	 * @param string[]|null $required   Names of the required ones; all of them when left out.
	 *
	 * @return array
	 */
	private function input( array $properties, $required = null ) {
		return [
			'type'                 => 'object',
			'properties'           => $properties,
			'required'             => $required ?? array_keys( $properties ),
			'additionalProperties' => false,
		];
	}

	/**
	 * Output schema.
	 *
	 * @param array $properties Properties.
	 *
	 * @return array
	 */
	private function output( array $properties ) {
		return [
			'type'       => 'object',
			'properties' => $properties,
		];
	}
}
