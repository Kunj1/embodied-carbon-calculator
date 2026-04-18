<?php
require __DIR__ . '/../lib/bootstrap.php';

// Returns the full material catalog for the assignment UI.
JsonResponse::ok(IceLookup::fullCatalog());
