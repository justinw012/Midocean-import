<?php
defined( 'ABSPATH' ) || exit;

class MDO_Settings {
	const OPTION = 'mdo_settings';

	public static function defaults() {
		return array(
			'api_key'          => '',
			'language'         => 'nl',
			'categories'       => array(), // paden "Niveau1 > Niveau2 > Niveau3"
			'hidden_categories'=> array(), // geïmporteerd, maar niet zichtbaar in de winkel
			'margin_product'   => 2.0,
			'margin_print'     => 1.3,
			'margin_setup'     => 1.2,
			'setup_per_colour' => 1,
			'new_status'       => 'draft',
			'overwrite_texts'  => 0,
			'name_format'      => 'short_name', // short_name | short | name | name_short
			'rename_existing'  => 0,
			'update_slug'      => 1,
			'backorders'       => 'notify', // Midocean-producten zijn altijd bestelbaar
			'configurator'     => 1,
			'shop_hover'       => 1,
			'lead_proof'       => 1,
			'lead_transport'   => 2,
			'lead_margin'      => 1,
			'lead_table'       => self::LEAD_DEFAULT,
			'badge_new_days'   => 90,
			'qty_note'         => 'Bij bedrukte artikelen kan de geleverde hoeveelheid tot 5% afwijken. Ontvang je minder, dan krijg je het verschil terug.',
			'quote_days'       => 30,
			'quote_contact'    => '',
			'hover_logo'       => 0,
			'hover_trim'       => 1,
			'filter_on'        => 1,
			'filter_sidebar'   => 1, // zijbalk van het thema verbergen op shoppagina's
			'img_bg'           => '#F3F1EC',
			'home_title'       => "Upload je logo.\nZie het meteen.\nWeet direct de prijs.",
			'home_text'        => 'Kies een product, plaats je logo en zie de totaalprijs inclusief bedrukking. Zonder offerte aan te vragen.',
			'home_stats'       => 0,
			'compact_crumbs'   => 1, // grote titelbalk van het thema vervangen door één smalle regel
			'brand_grad'       => 1,
			'footer_on'        => 1,
			'footer_text'      => 'Promotieartikelen met je eigen logo. Je ziet direct een voorbeeld en de prijs inclusief bedrukking.',
			'footer_email'     => '',
			'footer_phone'     => '',
			'footer_address'   => '',
			'footer_kvk'       => '',
			'footer_btw'       => '', // kleurverloop van het logo in de hele site
			'tax_toggle'       => 1, // klant kiest zelf incl./excl. btw
			// Over ons-pagina [promofun_over] (tekst van de oude pagina).
			'faq_text'         => '# Bestellen
V: Hoe bestel ik?
A: Kies een product, de kleur en het aantal. Upload je logo (of typ een tekst) en kies waar en hoe het erop komt. Je ziet direct een voorbeeld en de prijs inclusief bedrukking. Leg het in de winkelwagen en reken af.
V: Welke aantallen kan ik bestellen?
A: Kies een van de staffels (50, 100, 250, 500, 1.000 of 2.500+) of vul via "Ander aantal" zelf een aantal in. Hoe meer stuks, hoe lager de prijs per stuk. Is een paar stuks meer in totaal goedkoper, dan zie je dat meteen.
V: Kan ik meerdere producten in één bestelling doen?
A: Ja. Stel elk product samen en leg het in de winkelwagen. Je rekent alles in één keer af.
V: Wat als een product niet (genoeg) op voorraad is?
A: Je kunt het gewoon bestellen en betalen. Na je bestelling laten we je weten wanneer het geleverd wordt.
V: Krijg ik precies het aantal dat ik bestel?
A: {hoeveelheid}
# Logo en bedrukking
V: Welke bestanden kan ik uploaden?
A: PDF, AI, EPS, SVG, PNG en JPG, tot 20 MB. Het beste is een vectorbestand (PDF, AI, EPS of SVG): dat blijft scherp op elk formaat. Bij het uploaden staat een i-tje met tips.
V: Ik heb mijn logo nu niet bij de hand. Kan ik toch bestellen?
A: Ja. Sla het uploaden over en lever je logo later aan; we nemen na je bestelling contact met je op.
V: Zie ik vooraf hoe het eruit komt te zien?
A: Je ziet direct een voorbeeld op het product; dat is een indicatie. Voordat we gaan drukken krijg je een drukproef ter goedkeuring.
V: Welke bedrukkingstechnieken zijn er?
A: Dat verschilt per product: bijvoorbeeld zeefdruk, tampondruk, gravure, full colour of borduren. Bij elk product zie je welke technieken en drukposities er kunnen, met het prijsverschil.
V: Wat zijn instelkosten?
A: Eenmalige kosten per bedrukking om de drukmachine klaar te maken. Ze zitten al verwerkt in de prijs per stuk die je ziet.
# Prijzen, betalen en offerte
V: Zijn de prijzen inclusief bedrukking?
A: Ja, de prijs per stuk is inclusief bedrukking en instelkosten. Met de schakelaar bovenaan kies je zelf of je prijzen inclusief of exclusief btw ziet.
V: Hoe kan ik betalen?
A: {betaalmethoden}
V: Kan ik eerst een offerte krijgen?
A: Ja. Leg je producten in de winkelwagen en kies "Offerte aanvragen". Je krijgt de offerte per mail en betaalt pas als je akkoord bent.
# Levering
V: Hoe lang duurt het voordat ik mijn bestelling heb?
A: Bij elk product staat wanneer het klaar is bij jouw aantal ("Klaar rond …"). Dat is een indicatie, gerekend vanaf het goedkeuren van de drukproef.
V: Wat zijn de verzendkosten?
A: {verzendkosten}
# Retourneren
V: Kan ik een bestelling retourneren?
A: Bedrukte artikelen worden speciaal voor jou gemaakt en kunnen daarom niet geretourneerd worden. Is er iets mis met je bestelling? Neem dan zo snel mogelijk contact met ons op.',
			'retour_text'      => 'Bedrukte artikelen maken we speciaal voor jou, met jouw logo of tekst. Ze kunnen daarom niet geretourneerd of omgeruild worden. Voordat we gaan drukken, krijg je altijd een drukproef ter goedkeuring.'."\n".''."\n".'Is er iets mis met je bestelling, bijvoorbeeld beschadigd of anders dan de goedgekeurde drukproef? Neem dan zo snel mogelijk contact met ons op via {email} of {telefoon}, dan lossen we het samen op.',
			'over_title'       => 'PromoFun: de specialist in promotieartikelen voor jouw merk',
			'over_intro'       => "Bij PromoFun helpen we bedrijven hun merkidentiteit te versterken met unieke promotieartikelen. Onze aanpak en hoogwaardige producten zorgen ervoor dat onze klanten blijvende indrukken achterlaten bij hun doelgroepen.\n\nMet onze focus op kwaliteit en creativiteit realiseren we succesvolle campagnes voor uiteenlopende klanten, wat leidt tot meer merkbekendheid en klantloyaliteit.",
			'over_story_title' => 'Van concept tot succes: onze reis',
			'over_story'       => "PromoFun werd opgericht met één doel: bedrijven helpen hun boodschap effectief over te brengen. Sinds onze oprichting bouwen we aan een sterke reputatie met promotieartikelen die echte impact maken. Door de jaren heen zijn we gegroeid en hebben we ons assortiment uitgebreid, zodat we nog beter aansluiten op de behoeften van onze klanten.\n\nWat begon als een klein familiebedrijf, is uitgegroeid tot een vaste partner op het gebied van promotieartikelen, met een brede klantenbasis en een betrokken team.",
			'over_mission'     => 'Bij PromoFun is onze missie om merken te laten schitteren met creatieve en opvallende promotieartikelen die een blijvende band creëren met hun doelgroep.',
			'over_values'      => 'Wij geloven in kwaliteit, creativiteit en klantgerichtheid. Deze waarden drijven ons om altijd het beste te leveren aan onze klanten.',
			'over_team'        => "Marcel Wolterinck | Eigenaar\nJustin Wolterinck | Product & web\nAnnette Wolterinck | Sales",
			'home_products'    => '',
			'home_hero'        => '',
		);
	}

	public static function all() {
		$saved = get_option( self::OPTION, array() );
		$all   = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		$all['footer_email'] = strtolower( trim( (string) $all['footer_email'] ) ); // e-mailadressen altijd in kleine letters tonen
		return $all;
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	public static function update( array $values ) {
		update_option( self::OPTION, array_merge( self::all(), $values ), false );
	}

	public static function upload_dir() {
		$up = wp_upload_dir();
		return array(
			'base' => trailingslashit( $up['basedir'] ) . 'midocean-import/',
			'url'  => trailingslashit( $up['baseurl'] ) . 'midocean-import/',
		);
	}

	/**
	 * Productiedagen (werkdagen) volgens Midocean, per 250 stuks oplopend tot 3000.
	 * Bron: midocean.com, pagina "Challenging all lead times" (stand november 2026). Aan te passen bij Instellingen.
	 */
	const LEAD_DEFAULT = "tampondruk metaal|tampondruk glas|keramiek = 2,3,4,4,5,5,6,6,7,7,7,7\ntampondruk = 1,2,3,3,4,4,5,5,6,6,6,6\nzeefdruk textiel = 1,1,3,3,4,4,5,5,6,6,6,6\nzeefdruk|rondzeefdruk = 2,3,4,4,5,5,6,6,7,7,7,7\nlaser|graveer|gravure = 1,2,3,3,4,4,5,5,6,6,7,7\ndoming = 5,6,7,7,8,8,9,9,10,10,11,11\ndigita|label|inlay = 1,2,3,3,4,4,5,5,6,6,7,7\n* = 2,3,4,4,5,5,6,6,7,7,7,7";

	public static function cache_dir( $sub = '' ) {
		$dir = self::upload_dir()['base'] . 'cache/' . ( $sub ? trailingslashit( $sub ) : '' );
		wp_mkdir_p( $dir );
		return $dir;
	}

	public static function ensure_dirs() {
		$base = self::upload_dir()['base'];
		foreach ( array( '', 'cache/', 'logos/' ) as $sub ) {
			wp_mkdir_p( $base . $sub );
			if ( ! file_exists( $base . $sub . 'index.html' ) ) {
				file_put_contents( $base . $sub . 'index.html', '' );
			}
		}
		// Cachebestanden zijn niet bedoeld voor bezoekers.
		if ( ! file_exists( $base . 'cache/.htaccess' ) ) {
			file_put_contents( $base . 'cache/.htaccess', "Require all denied\nDeny from all\n" );
		}
	}
}
