{**
 * Csomagpiac – a választott átvételi pont a vásárlói fiók rendelés részletei oldalán.
 *}
<section class="box csp-order-point">
  <h3 class="h4">{$csp_title}</h3>
  <p class="mb-0">
    <strong>{$csp_point.name}</strong>{if $csp_point.typeName} <span class="text-muted">({$csp_point.typeName})</span>{/if}<br>
    {$csp_point.zip} {$csp_point.city}, {$csp_point.address}
  </p>
</section>
