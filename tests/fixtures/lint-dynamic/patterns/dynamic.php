<?php
/**
 * Title: Dynamic
 * Slug: lint-dynamic/dynamic
 */

?>
<!-- wp:paragraph {"textColor":"tone-<?php echo 1; ?>"} -->
<p style="color:var(--wp--preset--color--tone-<?php echo 1; ?>)">x</p>
<!-- /wp:paragraph -->
<!-- wp:image {"id":<?php echo (int) $args["id"]; ?>,"textColor":"nope"} -->
<figure></figure>
<!-- /wp:image -->
<!-- wp:paragraph {<?php echo $first; ?>"textColor":"nada"} -->
<p>x</p>
<!-- /wp:paragraph -->
<!-- wp:paragraph {"textColor":broken} -->
<p>x</p>
<!-- /wp:paragraph -->
