<?php
/** Run with php tests/contacts.php; contact extraction and lossless conversion. */
require __DIR__ . '/../src/Contact.php';

function check_contact( $actual, $expected, $message ) {
	if ( $actual !== $expected ) {
		throw new RuntimeException( $message );
	}
}

$biography = '<!-- wp:paragraph --><p>She moved to Canada in 2000.</p><!-- /wp:paragraph -->' . "\n\n";
$address = "\n\n" . '<!-- wp:paragraph --><p>Example Person<br>12 Example Road<br>Calgary</p><!-- /wp:paragraph -->';
$phone = "\n\n" . '<!-- wp:paragraph --><p>Mobile: +1 (403) 555-0100<br><a href="mailto:person@example.org">Email</a></p><!-- /wp:paragraph -->';
$photo = "\n\n" . '<!-- wp:image --><figure><img src="family.jpg" alt="Family" /></figure><!-- /wp:image -->';
foreach ( array( 'Contact Details', 'Kontaktdaten' ) as $label ) {
	$heading = '<!-- wp:heading {"level":4} --><h4 class="wp-block-heading">' . $label . '</h4><!-- /wp:heading -->';
	$section = $heading . $address . $phone;
	$original = $biography . $section . $photo;
	$converted = Family_Wiki\Contact::convert_legacy( $original );
	$expected = $biography . '<!-- wp:family-wiki/contact -->' . "\n" . '<div class="wp-block-family-wiki-contact">' . $section . '</div>' . "\n" . '<!-- /wp:family-wiki/contact -->' . $photo;
	check_contact( $converted, $expected, 'Conversion must preserve every byte of addresses, links, biography and photos.' );
	check_contact( Family_Wiki\Contact::convert_legacy( $converted ), $expected, 'Running conversion again must not nest contact blocks.' );
}
$other = '<!-- wp:heading --><h2>Biography</h2><!-- /wp:heading -->' . $address;
check_contact( Family_Wiki\Contact::convert_legacy( $other ), $other, 'Unlabelled prose must not be interpreted as contact data.' );

$first = array( 'blockName' => 'family-wiki/contact', 'innerBlocks' => array(), 'innerHTML' => '<p>First address</p>' );
$second = array( 'blockName' => 'family-wiki/contact', 'innerBlocks' => array(), 'innerHTML' => '<p>Second address</p>' );
$group = array( 'blockName' => 'core/group', 'innerBlocks' => array( $second ) );
$paragraph = array( 'blockName' => 'core/paragraph', 'innerBlocks' => array(), 'innerHTML' => '<p>Contact details in the biography</p>' );
check_contact( Family_Wiki\Contact::blocks( array( $paragraph, $first, $group ) ), array( $first, $second ), 'The directory must include nested contact blocks, in order, and exclude other prose.' );
echo "Contact extraction and lossless English/German conversion checks passed.\n";
