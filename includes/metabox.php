<?php
/**
 * "ProductMuse" box on the product edit screen, plus the store-wide settings.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_init', function () {
	register_setting( 'productmuse', 'productmuse_tone', array(
		'type'              => 'string',
		'default'           => 'friendly',
		'sanitize_callback' => function ( $v ) {
			return array_key_exists( $v, productmuse_tone_options() ) ? $v : 'friendly';
		},
	) );
	register_setting( 'productmuse', 'productmuse_store_notes', array(
		'type'              => 'string',
		'sanitize_callback' => 'sanitize_textarea_field',
	) );

	add_settings_section( 'productmuse_voice', __( 'Store voice', 'productmuse' ), '__return_false', 'productmuse' );

	add_settings_field( 'productmuse_tone', __( 'Default tone', 'productmuse' ), function () {
		$current = get_option( 'productmuse_tone', 'friendly' );
		echo '<select name="productmuse_tone">';
		foreach ( productmuse_tone_options() as $key => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $key ), selected( $current, $key, false ), esc_html( $label ) );
		}
		echo '</select>';
	}, 'productmuse', 'productmuse_voice' );

	add_settings_field( 'productmuse_store_notes', __( 'About your store', 'productmuse' ), function () {
		printf(
			'<textarea name="productmuse_store_notes" rows="4" class="large-text" placeholder="%s">%s</textarea>',
			esc_attr__( 'e.g. Handmade leather goods from Florida. We say "bag", never "purse". Free returns for 30 days.', 'productmuse' ),
			esc_textarea( get_option( 'productmuse_store_notes', '' ) )
		);
		echo '<p class="description">' . esc_html__( 'Sent with every request, so the copy sounds like you.', 'productmuse' ) . '</p>';
	}, 'productmuse', 'productmuse_voice' );
} );

add_action( 'add_meta_boxes_product', function () {
	add_meta_box( 'productmuse', __( 'ProductMuse', 'productmuse' ), 'productmuse_render_box', 'product', 'side', 'high' );
} );

function productmuse_render_box( $post ) {
	$tone = get_option( 'productmuse_tone', 'friendly' );
	?>
	<p>
		<label for="productmuse-notes"><?php esc_html_e( 'Notes for the writer (optional)', 'productmuse' ); ?></label>
		<textarea id="productmuse-notes" rows="3" style="width:100%" placeholder="<?php esc_attr_e( 'Key selling points, materials, who it is for…', 'productmuse' ); ?>"></textarea>
	</p>
	<p>
		<label for="productmuse-tone"><?php esc_html_e( 'Tone', 'productmuse' ); ?></label>
		<select id="productmuse-tone" style="width:100%">
			<?php foreach ( productmuse_tone_options() as $key => $label ) : ?>
				<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $tone, $key ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
	</p>
	<p>
		<button type="button" class="button button-primary" id="productmuse-go" data-product="<?php echo esc_attr( $post->ID ); ?>">
			<?php esc_html_e( 'Write descriptions', 'productmuse' ); ?>
		</button>
		<span class="spinner" id="productmuse-spin" style="float:none"></span>
	</p>
	<p class="description" id="productmuse-msg"><?php esc_html_e( 'Fills both description boxes. Nothing is saved until you click Update.', 'productmuse' ); ?></p>
	<?php
}

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || 'product' !== get_post_type() ) {
		return;
	}
	wp_enqueue_script( 'productmuse', plugins_url( 'assets/writer.js', __DIR__ ), array( 'jquery' ), PRODUCTMUSE_VERSION, true );
	wp_localize_script( 'productmuse', 'PRODUCTMUSE', array(
		'ajax'  => admin_url( 'admin-ajax.php' ),
		'nonce' => wp_create_nonce( 'productmuse_write' ),
		'i18n'  => array(
			'working' => __( 'Writing… this takes a few seconds.', 'productmuse' ),
			'done'    => __( 'Done. Review the text, then click Update to save.', 'productmuse' ),
			'confirm' => __( 'Replace the current descriptions?', 'productmuse' ),
			'noTitle' => __( 'Give the product a name first.', 'productmuse' ),
		),
	) );
} );

add_action( 'wp_ajax_productmuse_write', function () {
	check_ajax_referer( 'productmuse_write' );

	$id = isset( $_POST['product'] ) ? absint( $_POST['product'] ) : 0;
	if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
		wp_send_json_error( array( 'message' => __( 'Not allowed.', 'productmuse' ) ), 403 );
	}
	$product = wc_get_product( $id );
	if ( ! $product ) {
		wp_send_json_error( array( 'message' => __( 'Product not found.', 'productmuse' ) ), 404 );
	}

	// Use the name typed on screen, even if it isn't saved yet.
	$title = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
	if ( '' !== $title ) {
		$product->set_name( $title );
	}

	$notes = isset( $_POST['notes'] ) ? mb_substr( sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ), 0, 1500 ) : '';
	$tone  = isset( $_POST['tone'] ) ? sanitize_key( $_POST['tone'] ) : '';

	$out = productmuse_write( $product, $notes, $tone );
	if ( is_wp_error( $out ) ) {
		wp_send_json_error( array( 'message' => $out->get_error_message() ), 502 );
	}
	wp_send_json_success( $out );
} );
