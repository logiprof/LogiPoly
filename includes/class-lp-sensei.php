<?php
/**
 * Lecture des questions Sensei (type de contenu « question »), sans jamais les modifier.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LP_Sensei {

	/**
	 * Données d'une question pour l'appli.
	 *
	 * @param int   $id          ID Sensei.
	 * @param bool  $with_answer Inclure la réponse.
	 * @param int   $seed        Graine pour mélanger les choix (toujours le même ordre pour un tirage).
	 * @param array $row         Ligne de la banque (titre de secours).
	 */
	public static function payload( $id, $with_answer = false, $seed = 0, $row = array() ) {
		$post = get_post( $id );
		$out  = array(
			'id'      => (int) $id,
			'type'    => 'single-line',
			'texte'   => $row['titre'] ?? '',
			'contenu' => '',
			'image'   => '',
			'choix'   => array(),
		);
		if ( ! $post || 'question' !== $post->post_type ) {
			if ( $with_answer ) {
				$out['reponse']     = array();
				$out['explication'] = 'Question introuvable dans Sensei : vérifiez-la sur le site.';
			}
			return $out;
		}

		$type           = self::type( $id );
		$out['type']    = $type;
		$out['texte']   = html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
		$content        = trim( (string) $post->post_content );
		$html           = $content ? wp_kses_post( wpautop( strip_shortcodes( $content ) ) ) : '';
		$html           = preg_replace( '#<img(?![^>]*\ssrc=["\'][^"\']+)[^>]*>#i', '', $html );
		$html           = preg_replace( '#<(p|div|figure|span)[^>]*>(\s|&nbsp;|\x{00A0}|<br\s*/?>)*</\1>#iu', '', $html );
		$out['contenu'] = '' === trim( wp_strip_all_tags( $html ) ) && false === stripos( $html, '<img' ) ? '' : trim( $html );
		$media          = (int) get_post_meta( $id, '_question_media', true );
		if ( $media && wp_attachment_is_image( $media ) ) {
			$out['image'] = (string) wp_get_attachment_image_url( $media, 'large' );
		}

		$right = get_post_meta( $id, '_question_right_answer', true );
		$wrong = get_post_meta( $id, '_question_wrong_answers', true );
		$right = is_array( $right ) ? array_values( array_filter( array_map( 'strval', $right ), 'strlen' ) ) : ( '' === (string) $right ? array() : array( (string) $right ) );
		$wrong = is_array( $wrong ) ? array_values( array_filter( array_map( 'strval', $wrong ), 'strlen' ) ) : array();

		$answer = array();
		switch ( $type ) {
			case 'multiple-choice':
				$choices = self::shuffle( array_merge( $right, $wrong ), $seed ? $seed : $id );
				$letters = range( 'A', 'Z' );
				foreach ( $choices as $i => $c ) {
					$out['choix'][] = array( 'lettre' => $letters[ $i ] ?? '', 'texte' => wp_strip_all_tags( $c ) );
					if ( in_array( $c, $right, true ) ) {
						$answer[] = ( $letters[ $i ] ?? '' ) . ' · ' . wp_strip_all_tags( $c );
					}
				}
				break;
			case 'boolean':
				$out['choix'] = array(
					array( 'lettre' => 'V', 'texte' => 'Vrai' ),
					array( 'lettre' => 'F', 'texte' => 'Faux' ),
				);
				$answer[]     = ( 'true' === strtolower( $right[0] ?? '' ) ) ? 'Vrai' : 'Faux';
				break;
			case 'gap-fill':
				$parts        = explode( '||', $right[0] ?? '' );
				$out['texte'] = trim( ( $parts[0] ?? '' ) . ' … ' . ( $parts[2] ?? '' ) );
				if ( '' === trim( $out['texte'], ' …' ) ) {
					$out['texte'] = html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
				}
				$answer[] = str_replace( '|', ' / ', $parts[1] ?? '' );
				break;
			case 'ordering':
				$out['choix'] = array_map(
					function ( $t ) {
						return array( 'lettre' => '•', 'texte' => wp_strip_all_tags( $t ) );
					},
					self::shuffle( $right, $seed ? $seed : $id )
				);
				$answer       = array_map( 'wp_strip_all_tags', $right );
				break;
			default: // single-line, multi-line, file-upload.
				$answer = array_map( 'wp_strip_all_tags', $right );
				if ( ! $answer ) {
					$notes  = (string) get_post_meta( $id, '_question_grading_notes', true );
					$answer = $notes ? array( wp_strip_all_tags( $notes ) ) : array();
				}
		}

		if ( $with_answer ) {
			$out['reponse']     = $answer;
			$feedback           = (string) get_post_meta( $id, '_answer_feedback', true );
			$out['explication'] = $feedback ? wp_strip_all_tags( $feedback ) : '';
		}
		return $out;
	}

	public static function type( $id ) {
		$terms = wp_get_post_terms( $id, 'question-type', array( 'fields' => 'slugs' ) );
		if ( is_wp_error( $terms ) || ! $terms ) {
			return 'multiple-choice';
		}
		return (string) $terms[0];
	}

	private static function shuffle( $items, $seed ) {
		$keyed = array();
		foreach ( $items as $i => $it ) {
			$keyed[ md5( $seed . '|' . $i . '|' . $it ) ] = $it;
		}
		ksort( $keyed );
		return array_values( $keyed );
	}
}
