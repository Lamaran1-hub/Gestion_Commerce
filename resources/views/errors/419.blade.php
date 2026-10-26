@include('errors._page', [
    'code' => 419,
    'titre' => 'Votre session a expiré',
    'message' => 'Par sécurité, reconnectez-vous puis réessayez.',
    'boutonTexte' => 'Réessayer',
    'boutonHref' => request()->header('referer') ?: url('/'),
])
