@include('errors._page', [
    'code' => 403,
    'titre' => "Vous n'avez pas accès à cette page",
    'message' => $exception->getMessage() ?: "Demandez à l'administrateur de votre boutique de vous donner ce droit.",
])
