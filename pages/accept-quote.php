<?php
/**
 * Alte Adresse zum Annehmen eines Angebots. Angenommen wird nur noch angemeldet im Kundenbereich unter „Bestellungen“:
 * Dort prüft die Seite, dass der Auftrag dem Kunden gehört. Früher nahm diese Seite ein Angebot ohne Anmeldung an,
 * allein mit der Auftragsnummer im Link.
 */
$target = '/dashboard/orders';
if (!isLoggedIn()) {
    header('Location: /login?redirect=' . urlencode($target));
    exit;
}
header('Location: ' . $target);
exit;
