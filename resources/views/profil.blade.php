@extends('layouts.app')
@section('titre', 'Mon profil')
@section('contenu')
    <div class="entete-page"><h1>Mon profil</h1></div>
    <div class="row g-4">
        <div class="col-lg-6">
            <form method="post" action="{{ route('profil.update') }}" class="bloc">
                @csrf @method('put')
                <div class="bloc-entete"><h2 class="mb-0">Informations</h2></div>
                <div class="bloc-corps row g-3">
                    <div class="col-sm-6"><label class="form-label" for="prenom">Prénom</label>
                        <input name="prenom" id="prenom" value="{{ old('prenom', $user->prenom) }}" class="form-control" required></div>
                    <div class="col-sm-6"><label class="form-label" for="nom">Nom</label>
                        <input name="nom" id="nom" value="{{ old('nom', $user->nom) }}" class="form-control" required></div>
                    <div class="col-sm-6"><label class="form-label" for="email">E-mail</label>
                        <input type="email" name="email" id="email" value="{{ old('email', $user->email) }}" class="form-control" required data-initial="{{ $user->email }}"></div>
                    {{-- Changer l'adresse de connexion demande le mot de passe (et l'ancienne adresse est prévenue) --}}
                    <div class="col-12 {{ $errors->has('mot_de_passe_email') || old('email', $user->email) !== $user->email ? '' : 'd-none' }}" id="blocMdpEmail">
                        <label class="form-label" for="mot_de_passe_email">Mot de passe actuel <span class="text-doux small">(obligatoire pour changer d'adresse e-mail)</span></label>
                        <input type="password" name="mot_de_passe_email" id="mot_de_passe_email" class="form-control @error('mot_de_passe_email') is-invalid @enderror" autocomplete="current-password">
                        @error('mot_de_passe_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">Un message de sécurité sera envoyé à votre ancienne adresse.</div></div>
                    <div class="col-sm-6"><label class="form-label" for="telephone">Téléphone</label>
                        <input type="tel" autocomplete="tel" name="telephone" id="telephone" value="{{ old('telephone', $user->telephone) }}" class="form-control"></div>
                    <div class="col-12"><div class="form-check form-switch">
                        <input type="hidden" name="recevoir_nouveautes" value="0">
                        <input type="checkbox" name="recevoir_nouveautes" value="1" id="recevoir_nouveautes" class="form-check-input" @checked(old('recevoir_nouveautes', $user->recevoir_nouveautes))>
                        <label for="recevoir_nouveautes" class="form-check-label">Recevoir les nouveautés et mises à jour du logiciel par e-mail</label></div>
                        <div class="form-text">Les e-mails importants (paiement, échéance de licence, sécurité du compte) sont toujours envoyés.</div></div>
                    <div class="col-12"><button class="btn btn-primary">Enregistrer</button></div>
                </div>
            </form>
        </div>
        <div class="col-lg-6">
            <form method="post" action="{{ route('profil.mot-de-passe') }}" class="bloc {{ $user->doit_changer_mot_de_passe ? 'border-primary' : '' }}" id="mot-de-passe">
                @csrf @method('put')
                <div class="bloc-entete"><h2 class="mb-0">Changer de mot de passe</h2></div>
                <div class="bloc-corps row g-3">
                    @if ($user->doit_changer_mot_de_passe)
                        <div class="col-12"><div class="alert alert-info small mb-0"><i class="bi bi-info-circle me-1"></i>
                            Dans « Mot de passe actuel », saisissez le <strong>mot de passe provisoire</strong> qui vous a été remis
                            (par l'administrateur de la boutique ou par l'éditeur). Choisissez ensuite un mot de passe personnel
                            d'au moins 8 caractères, avec des lettres et des chiffres.</div></div>
                    @endif
                    <div class="col-12"><label class="form-label" for="mot_de_passe_actuel">Mot de passe actuel</label>
                        <input type="password" name="mot_de_passe_actuel" id="mot_de_passe_actuel" class="form-control" required autocomplete="current-password"></div>
                    <div class="col-sm-6"><label class="form-label" for="password">Nouveau mot de passe</label>
                        <input type="password" name="password" id="password" class="form-control" required autocomplete="new-password"></div>
                    <div class="col-sm-6"><label class="form-label" for="password_confirmation">Confirmation</label>
                        <input type="password" name="password_confirmation" id="password_confirmation" class="form-control" required autocomplete="new-password"></div>
                    <div class="col-12"><button class="btn btn-primary">Changer le mot de passe</button></div>
                </div>
            </form>
        </div>
        @if ($user->boutique_id && $user->aPermission('ventes.creer'))
            <div class="col-lg-6">
                <div class="bloc" id="codePersonnel">
                    <div class="bloc-entete flex-wrap gap-2"><h2 class="mb-0"><i class="bi bi-arrow-left-right me-1"></i>Code personnel (caisse partagée)</h2>
                        @if ($user->code_personnel)<span class="etat etat-ok">Code choisi</span>@else<span class="etat etat-neutre">Pas de code</span>@endif</div>
                    <div class="bloc-corps">
                        <p class="small text-doux">Sur une caisse partagée entre plusieurs vendeurs, choisissez votre nom puis tapez ce code :
                            la vente vous sera attribuée (commissions, objectifs, caisse du jour). Ne le donnez à personne.</p>
                        <form method="post" action="{{ route('profil.code-personnel') }}" class="row g-3">
                            @csrf @method('put')
                            <div class="col-sm-6"><label class="form-label" for="code_personnel">{{ $user->code_personnel ? 'Nouveau code' : 'Code' }} (4 à 6 chiffres)</label>
                                <input type="password" name="code_personnel" id="code_personnel" class="form-control" inputmode="numeric" pattern="\d{4,6}" maxlength="6" required autocomplete="off"></div>
                            <div class="col-sm-6"><label class="form-label" for="code_personnel_confirmation">Confirmation</label>
                                <input type="password" name="code_personnel_confirmation" id="code_personnel_confirmation" class="form-control" inputmode="numeric" pattern="\d{4,6}" maxlength="6" required autocomplete="off"></div>
                            <div class="col-12 d-flex flex-wrap gap-2">
                                <button class="btn btn-primary">{{ $user->code_personnel ? 'Changer le code' : 'Choisir ce code' }}</button>
                                @if ($user->code_personnel)
                                    <button type="submit" form="retirerCodePersonnel" class="btn btn-outline-danger">Retirer mon code</button>
                                @endif
                            </div>
                        </form>
                        @if ($user->code_personnel)
                            <form method="post" action="{{ route('profil.code-personnel') }}" id="retirerCodePersonnel" data-confirmer="Retirer votre code personnel ? Vous ne pourrez plus être choisi dans « Changer de vendeur » tant que vous n'en aurez pas repris un." data-confirmer-bouton="Retirer">
                                @csrf @method('delete')
                            </form>
                        @endif
                    </div>
                </div>
            </div>
        @endif
        @if (\App\Services\AccordResponsable::estResponsable($user) && $user->boutique_id)
            <div class="col-lg-6">
                <div class="bloc" id="codeAccord">
                    <div class="bloc-entete flex-wrap gap-2"><h2 class="mb-0"><i class="bi bi-key me-1"></i>Code d'accord du responsable</h2>
                        @if ($user->code_accord)<span class="etat etat-ok">Code choisi</span>@else<span class="etat etat-neutre">Pas de code</span>@endif</div>
                    <div class="bloc-corps">
                        <p class="small text-doux">À la caisse, une remise au-delà du maximum de la boutique, ou faite par un vendeur sans droit de remise,
                            passe quand vous choisissez votre nom et tapez ce code. Ne le donnez à personne : chaque accord est noté à votre nom.</p>
                        <form method="post" action="{{ route('profil.code-accord') }}" class="row g-3">
                            @csrf @method('put')
                            <div class="col-sm-6"><label class="form-label" for="code_accord">{{ $user->code_accord ? 'Nouveau code' : 'Code' }} (4 à 6 chiffres)</label>
                                <input type="password" name="code_accord" id="code_accord" class="form-control" inputmode="numeric" pattern="\d{4,6}" maxlength="6" required autocomplete="off"></div>
                            <div class="col-sm-6"><label class="form-label" for="code_accord_confirmation">Confirmation</label>
                                <input type="password" name="code_accord_confirmation" id="code_accord_confirmation" class="form-control" inputmode="numeric" pattern="\d{4,6}" maxlength="6" required autocomplete="off"></div>
                            <div class="col-12"><label class="form-label" for="mot_de_passe_code">Votre mot de passe</label>
                                <input type="password" name="mot_de_passe_code" id="mot_de_passe_code" class="form-control" required autocomplete="current-password"></div>
                            <div class="col-12 d-flex flex-wrap gap-2">
                                <button class="btn btn-primary">{{ $user->code_accord ? 'Changer le code' : 'Choisir ce code' }}</button>
                                @if ($user->code_accord)
                                    <button type="submit" form="retirerCodeAccord" class="btn btn-outline-danger">Retirer mon code</button>
                                @endif
                            </div>
                        </form>
                        @if ($user->code_accord)
                            <form method="post" action="{{ route('profil.code-accord') }}" id="retirerCodeAccord" data-confirmer="Retirer votre code ? Vous ne pourrez plus accorder de remise depuis la caisse d'un vendeur." data-confirmer-bouton="Retirer">
                                @csrf @method('delete')
                            </form>
                        @endif
                    </div>
                </div>
            </div>
        @endif
        @if ($connexions->isNotEmpty())
            <div class="col-12">
                <div class="bloc" id="connexions">
                    <div class="bloc-entete"><h2 class="mb-0"><i class="bi bi-clock-history me-1"></i>Dernières connexions à votre compte</h2></div>
                    <div class="table-responsive"><table class="table mb-0 align-middle">
                        <tbody>
                        @foreach ($connexions as $c)
                            <tr class="{{ $c->reussie ? '' : 'table-warning' }}">
                                <td class="text-nowrap small">{{ $c->created_at->format('d/m/Y H:i') }}<div class="text-doux">{{ $c->created_at->diffForHumans() }}</div></td>
                                <td><div class="fw-semibold small">{{ $c->appareil }}</div><div class="small text-doux">{{ $c->ip ?: 'adresse inconnue' }}</div></td>
                                <td class="text-end">
                                    @if (! $c->reussie)<span class="etat etat-rupture">mot de passe incorrect</span>
                                    @elseif ($c->nouvel_appareil)<span class="etat etat-alerte">nouvel appareil</span>
                                    @else<span class="etat etat-ok">réussie</span>@endif</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table></div>
                    <div class="bloc-corps small text-doux border-top">Vous êtes prévenu par e-mail quand votre compte est ouvert sur un nouvel appareil, ou bloqué après plusieurs mots de passe incorrects.</div>
                </div>
            </div>
        @endif
        @if ($appareils->isNotEmpty())
            <div class="col-12">
                <div class="bloc" id="appareils">
                    <div class="bloc-entete flex-wrap gap-2"><h2 class="mb-0"><i class="bi bi-shield-lock me-1"></i>Appareils connectés à votre compte</h2>
                        @if ($appareils->count() > 1)
                            <form method="post" action="{{ route('profil.appareils.autres') }}" data-confirmer="Déconnecter tous vos autres appareils ? Ils devront se reconnecter avec votre mot de passe." data-confirmer-bouton="Oui, déconnecter">
                                @csrf @method('delete')<button class="btn btn-sm btn-outline-danger"><i class="bi bi-box-arrow-right me-1"></i>Déconnecter tous les autres</button></form>
                        @endif
                    </div>
                    <div class="table-responsive"><table class="table mb-0 align-middle">
                        <tbody>
                        @foreach ($appareils as $a)
                            <tr>
                                <td style="width:2.5rem"><i class="bi bi-{{ $a['icone'] }} fs-4 text-doux" aria-hidden="true"></i></td>
                                <td><div class="fw-semibold">{{ $a['appareil'] }} @if ($a['courant'])<span class="etat etat-ok ms-1">cet appareil</span>@endif</div>
                                    <div class="small text-doux">{{ $a['ip'] ?: 'adresse inconnue' }} · actif {{ $a['actif']->diffForHumans() }}</div></td>
                                <td class="text-end">@unless ($a['courant'])
                                    <form method="post" action="{{ route('profil.appareils.deconnecter', $a['empreinte']) }}" data-confirmer="Déconnecter cet appareil ({{ $a['appareil'] }}) ?" data-confirmer-bouton="Déconnecter">
                                        @csrf @method('delete')<button class="btn btn-sm btn-outline-secondary text-nowrap">Déconnecter</button></form>
                                @endunless</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table></div>
                    <div class="bloc-corps small text-doux border-top">Un appareil que vous ne reconnaissez pas ? Déconnectez-le puis changez votre mot de passe.</div>
                </div>
            </div>
        @endif
    </div>
@endsection
@push('scripts')
<script>
    // Le champ « mot de passe actuel » n'apparaît que si l'adresse e-mail change
    const champEmail = document.getElementById('email');
    champEmail.addEventListener('input', () => document.getElementById('blocMdpEmail').classList.toggle('d-none',
        champEmail.value.trim().toLowerCase() === champEmail.dataset.initial.toLowerCase()));
</script>
@endpush
