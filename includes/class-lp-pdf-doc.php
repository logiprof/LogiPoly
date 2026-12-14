<?php
/**
 * Mise en page PDF selon la charte logiPOLY (chargée seulement quand un PDF est créé).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LP_Pdf_Doc extends tFPDF {

	public $footer_text = 'logiPOLY';
	public $plain       = false; // page sans en-tête (diplôme)
	public $plain_pages = array(); // pages sans pied

	const ML = 18; // marge gauche (mm)
	const MR = 18;
	const W  = 174; // largeur utile A4

	public function setup() {
		$this->SetMargins( self::ML, 16, self::MR );
		$this->SetAutoPageBreak( true, 20 );
		$this->AliasNbPages();
		$this->AddFont( 'Archivo', '', 'ArchivoExpanded-ExtraBold.ttf', true );
		$this->AddFont( 'ArchivoSB', '', 'ArchivoExpanded-SemiBold.ttf', true );
		$this->AddFont( 'Inter', '', 'Inter-Regular.ttf', true );
		$this->AddFont( 'Inter', 'B', 'Inter-Bold.ttf', true );
		$this->AddFont( 'InterSB', '', 'Inter-SemiBold.ttf', true );
		$this->SetTitle( 'logiPOLY - Questions de la partie', true );
		$this->SetAuthor( 'LogiProf', true );
		$this->SetCreator( 'LogiPoly', true );
	}

	private function rgb( $hex ) {
		$hex = ltrim( $hex, '#' );
		return array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
	}
	private function fill( $hex ) {
		list( $r, $g, $b ) = $this->rgb( $hex );
		$this->SetFillColor( $r, $g, $b );
	}
	private function ink( $hex ) {
		list( $r, $g, $b ) = $this->rgb( $hex );
		$this->SetTextColor( $r, $g, $b );
	}
	private function line_color( $hex ) {
		list( $r, $g, $b ) = $this->rgb( $hex );
		$this->SetDrawColor( $r, $g, $b );
	}

	/** Rectangle à coins arrondis (script FPDF « RoundedRect »). */
	public function round_rect( $x, $y, $w, $h, $r, $style = 'F' ) {
		$k  = $this->k;
		$hp = $this->h;
		$op = ( 'F' === $style ) ? 'f' : ( ( 'FD' === $style || 'DF' === $style ) ? 'B' : 'S' );
		$my = 4 / 3 * ( M_SQRT2 - 1 );
		$this->_out( sprintf( '%.2F %.2F m', ( $x + $r ) * $k, ( $hp - $y ) * $k ) );
		$xc = $x + $w - $r;
		$yc = $y + $r;
		$this->_out( sprintf( '%.2F %.2F l', $xc * $k, ( $hp - $y ) * $k ) );
		$this->arc( $xc + $r * $my, $yc - $r, $xc + $r, $yc - $r * $my, $xc + $r, $yc );
		$xc = $x + $w - $r;
		$yc = $y + $h - $r;
		$this->_out( sprintf( '%.2F %.2F l', ( $x + $w ) * $k, ( $hp - $yc ) * $k ) );
		$this->arc( $xc + $r, $yc + $r * $my, $xc + $r * $my, $yc + $r, $xc, $yc + $r );
		$xc = $x + $r;
		$yc = $y + $h - $r;
		$this->_out( sprintf( '%.2F %.2F l', $xc * $k, ( $hp - ( $y + $h ) ) * $k ) );
		$this->arc( $xc - $r * $my, $yc + $r, $xc - $r, $yc + $r * $my, $xc - $r, $yc );
		$xc = $x + $r;
		$yc = $y + $r;
		$this->_out( sprintf( '%.2F %.2F l', $x * $k, ( $hp - $yc ) * $k ) );
		$this->arc( $xc - $r, $yc - $r * $my, $xc - $r * $my, $yc - $r, $xc, $yc - $r );
		$this->_out( $op );
	}
	private function arc( $x1, $y1, $x2, $y2, $x3, $y3 ) {
		$h = $this->h;
		$this->_out( sprintf( '%.2F %.2F %.2F %.2F %.2F %.2F c ', $x1 * $this->k, ( $h - $y1 ) * $this->k, $x2 * $this->k, ( $h - $y2 ) * $this->k, $x3 * $this->k, ( $h - $y3 ) * $this->k ) );
	}

	/** Bande des sept groupes. */
	public function strip( $x, $y, $w, $h ) {
		$g   = 1.2;
		$cw  = ( $w - 6 * $g ) / 7;
		foreach ( LP_Pdf::groups() as $i => $c ) {
			$this->fill( $c );
			$this->round_rect( $x + $i * ( $cw + $g ), $y, $cw, $h, min( 0.8, $h / 2 ) );
		}
	}

	public function Header() {
		if ( $this->plain ) {
			return;
		}
		if ( $this->PageNo() > 1 ) {
			$this->Image( LP_DIR . 'assets/logo-clair.png', self::ML, 9, 30 );
			$this->SetY( 20 );
		}
	}

	public function Footer() {
		if ( in_array( $this->PageNo(), $this->plain_pages, true ) ) {
			return;
		}
		$this->strip( self::ML, 284, 28, 1.6 );
		$this->SetXY( self::ML + 32, 282.2 );
		$this->SetFont( 'Inter', '', 8 );
		$this->ink( '5A606A' );
		$this->Cell( self::W - 32 - 20, 5, $this->footer_text, 0, 0, 'L' );
		$this->Cell( 20, 5, $this->PageNo() . ' / {nb}', 0, 0, 'R' );
	}

	/** Page de titre d'un plateau. */
	public function cover( $title, $line1, $line2, $count ) {
		$this->Image( LP_DIR . 'assets/logo-clair.png', self::ML, 16, 62 );
		$this->SetY( 40 );
		$this->SetFont( 'Archivo', '', 24 );
		$this->ink( '1B1E22' );
		$this->Cell( self::W, 11, LP_Pdf::clean( $title ), 0, 1 );
		$this->strip( self::ML, $this->GetY() + 1.5, 70, 2.4 );
		$this->Ln( 7 );
		$this->SetFont( 'InterSB', '', 11 );
		$this->ink( '4A4F57' );
		$this->MultiCell( self::W, 5.6, LP_Pdf::clean( $line1 ), 0, 'L' );
		$this->SetFont( 'Inter', '', 10 );
		$this->ink( '5A606A' );
		$this->MultiCell( self::W, 5.2, LP_Pdf::clean( $line2 ), 0, 'L' );
		$this->Ln( 3 );
		$y = $this->GetY();
		$this->fill( 'E7F3F4' );
		$this->round_rect( self::ML, $y, self::W, 14, 2.5 );
		$this->SetXY( self::ML + 5, $y + 2.2 );
		$this->SetFont( 'Archivo', '', 15 );
		$this->ink( '0B5F67' );
		$this->Cell( 16, 9.6, (string) $count, 0, 0, 'L' );
		$this->SetFont( 'Inter', '', 10 );
		$this->Cell( self::W - 26, 9.6, LP_I18N::t( $count > 1 ? 'questions vues sur ce plateau, avec leurs réponses. À relire pour réviser.' : 'question vue sur ce plateau, avec sa réponse. À relire pour réviser.' ), 0, 1, 'L' );
		$this->SetY( $y + 20 );
	}

	public static function money( $v ) {
		return null === $v ? '–' : number_format( (int) $v, 0, '.', '’' ) . ' $';
	}

	/** Classement du plateau (page de titre). */
	public function ranking( $rk ) {
		$full = ! empty( $rk['complet'] );
		$this->SetFont( 'Archivo', '', 14 );
		$this->ink( '1B1E22' );
		$this->Cell( self::W, 8, LP_Pdf::clean( LP_I18N::t( 'Classement' ) ), 0, 1 );
		$this->Ln( 1 );
		// Colonnes : rang, joueur, argent, titres, fortune, questions justes.
		$w = array( 14, 52, 26, 28, 28, 26 );
		$h = array( '', LP_I18N::t( 'Joueur' ), LP_I18N::t( 'Argent' ), LP_I18N::t( 'Titres' ), LP_I18N::t( 'Fortune' ), LP_I18N::t( 'Questions' ) );
		$this->SetFont( 'InterSB', '', 8.5 );
		$this->ink( '5A606A' );
		foreach ( $h as $i => $t ) {
			$this->Cell( $w[ $i ], 6, LP_Pdf::clean( $t ), 0, 0, $i > 1 ? 'R' : 'L' );
		}
		$this->Ln( 7 );
		foreach ( $rk['joueurs'] as $x ) {
			$y     = $this->GetY();
			$first = $full && 1 === (int) ( $x['rang'] ?? 0 );
			$this->fill( $first ? 'FFF7B3' : 'F4F2EC' );
			$this->round_rect( self::ML, $y, self::W, 10, 2 );
			if ( $first ) {
				$this->line_color( 'FEE906' );
				$this->SetLineWidth( 0.6 );
				$this->round_rect( self::ML, $y, self::W, 10, 2, 'D' );
			}
			$this->SetXY( self::ML, $y + 0.2 );
			$this->SetFont( 'Archivo', '', 12 );
			$this->ink( '1B1E22' );
			$this->Cell( $w[0], 9.6, $full ? ( (int) $x['rang'] ) . '.' : '', 0, 0, 'C' );
			$this->fill( ltrim( $x['couleur'], '#' ) );
			$this->round_rect( $this->GetX(), $y + 3.3, 3.4, 3.4, 1.7 );
			$this->SetX( $this->GetX() + 5.5 );
			$this->SetFont( 'InterSB', '', 10.5 );
			$this->Cell( $w[1] - 5.5, 9.6, LP_Pdf::clean( $x['prenom'] ) . ( ! empty( $x['elim'] ) ? ' (' . LP_Pdf::clean( LP_I18N::t( 'faillite' ) ) . ')' : '' ), 0, 0, 'L' );
			$this->SetFont( 'Inter', '', 10 );
			$this->ink( '4A4F57' );
			$this->Cell( $w[2], 9.6, self::money( $x['argent'] ), 0, 0, 'R' );
			$this->Cell( $w[3], 9.6, self::money( $x['titres'] ), 0, 0, 'R' );
			$this->SetFont( 'Inter', 'B', 10.5 );
			$this->ink( '1B1E22' );
			$this->Cell( $w[4], 9.6, self::money( $x['fortune'] ), 0, 0, 'R' );
			$this->SetFont( 'Inter', '', 10 );
			$this->ink( '0B5F67' );
			$this->Cell( $w[5] - 3, 9.6, (int) $x['justes'] . ' / ' . (int) $x['vues'], 0, 0, 'R' );
			$this->SetY( $y + 11.5 );
		}
		$this->Ln( 1 );
		$this->para( $full ? LP_I18N::t( 'Fortune = argent + prix d’achat des titres ; à égalité, le plus de réponses justes passe devant. Questions : réponses justes / questions tirées par le joueur.' ) : LP_I18N::t( 'Classement incomplet : le banquier n’a pas encore saisi l’argent de chacun (écran de fin de partie). Questions : réponses justes / questions tirées par le joueur.' ), 8.5, '5A606A' );
	}

	/** Diplôme du (des) gagnant(s) : une page à imprimer ou à partager. */
	public function diploma( $top, $rk, $line, $date ) {
		$this->plain = true;
		$this->AddPage();
		$this->plain         = false;
		$this->plain_pages[] = $this->PageNo();
		$this->SetAutoPageBreak( false );
		// Cadre aux couleurs des groupes.
		$this->fill( '1B1E22' );
		$this->round_rect( 10, 10, 190, 277, 6 );
		$this->fill( 'FFFFFF' );
		$this->round_rect( 16, 16, 178, 265, 4 );
		$this->strip( 26, 24, 158, 3 );
		$this->Image( LP_DIR . 'assets/logo-clair.png', 70, 38, 70 );
		$this->SetY( 74 );
		$this->SetFont( 'Archivo', '', 34 );
		$this->ink( '1B1E22' );
		$this->Cell( 0, 16, LP_Pdf::clean( LP_I18N::t( 'DIPLÔME' ) ), 0, 1, 'C' );
		$this->SetFont( 'InterSB', '', 13 );
		$this->ink( '4A4F57' );
		$this->Cell( 0, 8, LP_Pdf::clean( count( $top ) > 1 ? LP_I18N::t( 'Champions de la partie de logiPOLY' ) : LP_I18N::t( 'Champion·ne de la partie de logiPOLY' ) ), 0, 1, 'C' );
		$this->Ln( 10 );
		// Médaille.
		$cx = 105;
		$cy = $this->GetY() + 15;
		$this->fill( 'FEE906' );
		$this->round_rect( $cx - 15, $cy - 15, 30, 30, 15 );
		$this->fill( '1B1E22' );
		$this->round_rect( $cx - 11, $cy - 11, 22, 22, 11 );
		$this->SetXY( $cx - 11, $cy - 6 );
		$this->SetFont( 'Archivo', '', 16 );
		$this->ink( 'FEE906' );
		$this->Cell( 22, 12, '1', 0, 0, 'C' );
		$this->SetY( $cy + 22 );
		$names = implode( ' & ', array_map( function ( $x ) { return LP_Pdf::clean( $x['prenom'] ); }, $top ) );
		$size  = 40;
		$this->SetFont( 'Archivo', '', $size );
		while ( $size > 16 && $this->GetStringWidth( $names ) > 160 ) {
			$size -= 2;
			$this->SetFont( 'Archivo', '', $size );
		}
		$this->ink( '1B1E22' );
		$this->Cell( 0, $size * 0.5, $names, 0, 1, 'C' );
		$this->Ln( 4 );
		$this->SetFont( 'Inter', '', 12 );
		$this->ink( '4A4F57' );
		$this->Cell( 0, 7, LP_Pdf::clean( sprintf( LP_I18N::t( '1er rang sur %d joueurs · fortune %s' ), count( $rk['joueurs'] ), self::money( $top[0]['fortune'] ) ) ), 0, 1, 'C' );
		if ( 1 === count( $top ) && (int) $top[0]['vues'] > 0 ) {
			$this->Cell( 0, 7, LP_Pdf::clean( sprintf( LP_I18N::t( '%1$d réponses justes sur %2$d questions' ), (int) $top[0]['justes'], (int) $top[0]['vues'] ) ), 0, 1, 'C' );
		}
		// Podium des autres joueurs.
		$this->Ln( 10 );
		$this->SetFont( 'InterSB', '', 9 );
		$this->ink( '5A606A' );
		$this->Cell( 0, 6, LP_Pdf::clean( LP_I18N::t( 'Classement final' ) ), 0, 1, 'C' );
		$this->Ln( 1 );
		foreach ( $rk['joueurs'] as $x ) {
			$y = $this->GetY();
			if ( $y > 238 ) {
				break;
			}
			$this->fill( ltrim( $x['couleur'], '#' ) );
			$this->round_rect( 66, $y + 1.6, 3, 3, 1.5 );
			$this->SetXY( 56, $y );
			$this->SetFont( 'InterSB', '', 10 );
			$this->ink( '1B1E22' );
			$this->Cell( 9, 6.2, (int) $x['rang'] . '.', 0, 0, 'R' );
			$this->SetX( 71 );
			$this->Cell( 50, 6.2, LP_Pdf::clean( $x['prenom'] ), 0, 0, 'L' );
			$this->SetFont( 'Inter', '', 10 );
			$this->Cell( 30, 6.2, self::money( $x['fortune'] ), 0, 1, 'R' );
		}
		// Pied : partie et date.
		$this->SetXY( 16, 252 );
		$this->SetFont( 'InterSB', '', 10.5 );
		$this->ink( '1B1E22' );
		$this->Cell( 178, 6, LP_Pdf::clean( $line ), 0, 1, 'C' );
		$this->SetX( 16 );
		$this->SetFont( 'Inter', '', 10 );
		$this->ink( '5A606A' );
		$this->Cell( 178, 6, LP_Pdf::clean( $date ), 0, 1, 'C' );
		$this->strip( 26, 268, 158, 3 );
		$this->SetAutoPageBreak( true, 20 );
	}

	public function para( $txt, $size = 10, $color = '4A4F57' ) {
		$this->SetFont( 'Inter', '', $size );
		$this->ink( $color );
		$this->MultiCell( self::W, $size * 0.5, LP_Pdf::clean( $txt ), 0, 'L' );
	}

	/** Hauteur estimée d'un texte (mm). */
	private function lines_h( $txt, $w, $lh ) {
		$n = 0;
		foreach ( explode( "\n", $txt ) as $para ) {
			$n += max( 1, (int) ceil( $this->GetStringWidth( $para ) / max( 1, $w - 2 ) ) );
		}
		return $n * $lh;
	}

	/**
	 * Une question : repère, énoncé, choix (bonne réponse en vert), réponse, explication.
	 */
	public function question( $n, $q, $vues, $ratees, $img ) {
		$texte   = LP_Pdf::clean( $q['texte'] ?? '' );
		$contenu = LP_Pdf::clean( $q['contenu'] ?? '' );
		$rep     = array_map( array( 'LP_Pdf', 'clean' ), (array) ( $q['reponse'] ?? array() ) );
		$expl    = LP_Pdf::clean( $q['explication'] ?? '' );
		$choix   = (array) ( $q['choix'] ?? array() );
		$type    = $q['type'] ?? '';

		// Garder le début d'une question sur la même page.
		$this->SetFont( 'InterSB', '', 11 );
		$need = 14 + $this->lines_h( $texte, self::W - 12, 5.4 ) + min( 3, count( $choix ) ) * 6 + 12;
		if ( $this->GetY() + $need > 277 ) {
			$this->AddPage();
		}

		// Numéro + repère.
		$y = $this->GetY();
		$this->fill( '23272D' );
		$this->round_rect( self::ML, $y, 9, 6.2, 1.4 );
		$this->SetXY( self::ML, $y + 0.2 );
		$this->SetFont( 'Archivo', '', 9 );
		$this->ink( 'FFE500' );
		$this->Cell( 9, 6, (string) $n, 0, 0, 'C' );
		$label = trim( implode( ' · ', array_filter( array( $q['repere'] ?? ( $q['module'] ?? '' ), $q['theme'] ?? '' ) ) ) );
		$this->SetXY( self::ML + 12, $y + 0.2 );
		$this->SetFont( 'Inter', 'B', 8 );
		$this->ink( '0E7C86' );
		$meta = ( $vues > 1 ? LP_I18N::f( 'vue %d fois', $vues ) : '' ) . ( $ratees ? ( $vues > 1 ? ' · ' : '' ) . ( $ratees > 1 ? LP_I18N::f( 'ratée %d fois', $ratees ) : LP_I18N::t( 'ratée une fois' ) ) : '' );
		$this->Cell( self::W - 12 - 40, 6, function_exists( 'mb_strtoupper' ) ? mb_strtoupper( LP_Pdf::clean( $label ), 'UTF-8' ) : LP_Pdf::clean( $label ), 0, 0, 'L' );
		$this->SetFont( 'Inter', '', 8 );
		$this->ink( '5A606A' );
		$this->Cell( 40, 6, $meta, 0, 1, 'R' );
		$this->Ln( 1.5 );

		// Énoncé.
		$this->SetX( self::ML + 12 );
		$this->SetFont( 'InterSB', '', 11 );
		$this->ink( '1B1E22' );
		$this->MultiCell( self::W - 12, 5.4, $texte, 0, 'L' );
		if ( $contenu && $contenu !== $texte ) {
			$this->Ln( 0.8 );
			$this->SetX( self::ML + 12 );
			$this->SetFont( 'Inter', '', 9.5 );
			$this->ink( '4A4F57' );
			$this->MultiCell( self::W - 12, 4.8, $contenu, 0, 'L' );
		}
		if ( $img ) {
			$size = @getimagesize( $img ); // phpcs:ignore
			if ( $size && $size[0] > 0 ) {
				$w = min( 80, self::W - 12 );
				$h = $w * $size[1] / $size[0];
				if ( $h > 70 ) {
					$h = 70;
					$w = $h * $size[0] / $size[1];
				}
				if ( $this->GetY() + $h + 4 > 277 ) {
					$this->AddPage();
				}
				$this->Ln( 1.5 );
				try {
					$this->Image( $img, self::ML + 12, $this->GetY(), $w, $h );
					$this->SetY( $this->GetY() + $h + 1 );
				} catch ( Exception $e ) { // phpcs:ignore
				}
			}
		}

		// Choix : la ou les bonnes réponses en vert.
		if ( $choix && 'ordering' !== $type ) {
			$this->Ln( 1.5 );
			foreach ( $choix as $c ) {
				$txt  = LP_Pdf::clean( $c['texte'] ?? '' );
				$good = false;
				foreach ( $rep as $r ) {
					if ( $r === $txt || $r === ( $c['lettre'] ?? '' ) . ' · ' . $txt ) {
						$good = true;
					}
				}
				$this->SetFont( $good ? 'InterSB' : 'Inter', '', 10 );
				$h  = $this->lines_h( $txt, self::W - 22, 4.9 ) + 2.4;
				$y0 = $this->GetY();
				if ( $y0 + $h > 277 ) {
					$this->AddPage();
					$y0 = $this->GetY();
				}
				$this->fill( $good ? 'DDF1E6' : 'F3F1EC' );
				$this->round_rect( self::ML + 12, $y0, self::W - 12, $h, 1.6 );
				$this->SetXY( self::ML + 14, $y0 + 1.2 );
				$this->SetFont( 'Inter', 'B', 10 );
				$this->ink( $good ? '1F5C39' : '5A606A' );
				$this->Cell( 6, 4.9, (string) ( $c['lettre'] ?? '' ), 0, 0, 'L' );
				$this->SetFont( $good ? 'InterSB' : 'Inter', '', 10 );
				$this->ink( $good ? '1F5C39' : '1B1E22' );
				$this->MultiCell( self::W - 22, 4.9, $txt . ( $good ? '   (bonne réponse)' : '' ), 0, 'L' );
				$this->SetY( $y0 + $h + 1.2 );
			}
		}

		// Réponse attendue (sauf QCM et vrai/faux, déjà marqués).
		if ( $rep && ( ! $choix || 'ordering' === $type ) ) {
			$this->Ln( 1.5 );
			$lab = LP_I18N::t( 'ordering' === $type ? 'Bon ordre' : 'Réponse' );
			$txt = 'ordering' === $type ? implode( "\n", array_map( function ( $r, $i ) { return ( $i + 1 ) . '. ' . $r; }, $rep, array_keys( $rep ) ) ) : implode( "\n", $rep );
			$this->SetFont( 'InterSB', '', 10 );
			$h  = $this->lines_h( $txt, self::W - 16, 4.9 ) + 9;
			$y0 = $this->GetY();
			if ( $y0 + $h > 277 ) {
				$this->AddPage();
				$y0 = $this->GetY();
			}
			$this->fill( 'DDF1E6' );
			$this->round_rect( self::ML + 12, $y0, self::W - 12, $h, 1.8 );
			$this->SetXY( self::ML + 15, $y0 + 2 );
			$this->SetFont( 'Inter', 'B', 7.5 );
			$this->ink( '1F5C39' );
			$this->Cell( 60, 3.6, mb_strtoupper( $lab, 'UTF-8' ), 0, 1 );
			$this->SetX( self::ML + 15 );
			$this->SetFont( 'InterSB', '', 10 );
			$this->MultiCell( self::W - 18, 4.9, $txt, 0, 'L' );
			$this->SetY( $y0 + $h + 1 );
		}

		// Explication.
		if ( $expl ) {
			$this->Ln( 1.2 );
			$this->SetX( self::ML + 12 );
			$this->SetFont( 'Inter', 'B', 9 );
			$this->ink( '0B5F67' );
			$this->Cell( 22, 4.6, LP_I18N::t( 'Explication' ), 0, 0 );
			$this->SetFont( 'Inter', '', 9 );
			$this->ink( '4A4F57' );
			$this->MultiCell( self::W - 34, 4.6, $expl, 0, 'L' );
		}

		// Séparateur.
		$this->Ln( 3.5 );
		$this->line_color( 'D7D4CC' );
		$this->SetLineWidth( 0.25 );
		$this->Line( self::ML, $this->GetY(), self::ML + self::W, $this->GetY() );
		$this->Ln( 4.5 );
	}
}
