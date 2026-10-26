@include('errors._page', [
    'code' => 503,
    'titre' => 'Maintenance en cours',
    {{-- Laravel force toujours le message "Service Unavailable" ici (même avec `artisan down --message=`) : jamais $exception->getMessage() --}}
    'message' => 'Le site revient dans quelques instants. Merci de votre patience.',
    'boutonTexte' => 'Réessayer',
    'boutonHref' => url()->full(),
])
