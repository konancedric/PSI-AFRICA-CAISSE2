@if($tabProfilVisa->type_profil_visa == "tourisme")
    <a href="https://psiafrica.ci/je-definis-mon-profil-visa/profil-tourisme/informations-personnelles/{{ $tabProfilVisa->id*2812 }}/{{ sha1($tabProfilVisa->numero_profil_visa) }}" class="btn btn-info btn-sm text-white mt-2 mb-2" target="_blank" title="Modifier ou continuer les information - {{ $tabProfilVisa->objet }}"><i class="fa fa-angle-double-right"></i></a>
    @php($bgColor="primary")
@elseif($tabProfilVisa->type_profil_visa == "mineur")
    {{-- <a href="https://psiafrica.ci/je-definis-mon-profil-visa/profil-mineur/informations-personnelles/{{ $tabProfilVisa->id*2812 }}/{{ sha1($tabProfilVisa->numero_profil_visa) }}" class="btn btn-info btn-sm text-white mt-2 mb-2" target="_blank" title="Modifier ou continuer les information - {{ $tabProfilVisa->objet }}"><i class="fa fa-angle-double-right"></i></a> --}}
    @php($bgColor="warning")
@elseif($tabProfilVisa->type_profil_visa == "etude")
    {{-- <a href="https://psiafrica.ci/je-definis-mon-profil-visa/profil-etude/informations-personnelles/{{ $tabProfilVisa->id*2812 }}/{{ sha1($tabProfilVisa->numero_profil_visa) }}" class="btn btn-info btn-sm text-white mt-2 mb-2" target="_blank" title="Modifier ou continuer les information - {{ $tabProfilVisa->objet }}"><i class="fa fa-angle-double-right"></i></a> --}}
    @php($bgColor="info")
@elseif($tabProfilVisa->type_profil_visa == "travail")
    {{-- <a href="https://psiafrica.ci/je-definis-mon-profil-visa/profil-travail/informations-personnelles/{{ $tabProfilVisa->id*2812 }}/{{ sha1($tabProfilVisa->numero_profil_visa) }}" class="btn btn-info btn-sm text-white mt-2 mb-2" target="_blank" title="Modifier ou continuer les information - {{ $tabProfilVisa->objet }}"><i class="fa fa-angle-double-right"></i></a> --}}
    @php($bgColor="success")
@else
    
@endif