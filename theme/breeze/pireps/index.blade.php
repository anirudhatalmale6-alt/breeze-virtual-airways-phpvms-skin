{{-- Manual PIREPs removed at the VA's request (15 Nov 2026): flights are reported through ACARS. --}}
{{--
  Departure airport search (Dec 2026): type an ICAO code (e.g. KDEN) and the list
  shows only the pilot's OWN reports that departed that airport, sorted A to Z by
  arrival airport (newest first within each arrival). Clicking a column header
  still sorts by that column instead. "Clear" returns to the normal list.
--}}
@extends('app')
@section('title', trans_choice('common.pirep', 2))

@php
    $depSearch = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) request()->query('dep', '')));
    $depSearch = substr($depSearch, 0, 5);
    $depTotal = null;

    // 100 reports per page (phpVMS shows 15), for the normal list and the search alike.
    $perPage = 100;

    $withTrashed = function ($query) {
        return $query->withTrashed();
    };

    $ownQuery = \App\Models\Pirep::with([
            'aircraft'    => $withTrashed,
            'airline'     => $withTrashed,
            'arr_airport' => $withTrashed,
            'dpt_airport' => $withTrashed,
            'comments',
            'fares',
        ])
        ->where('user_id', \Illuminate\Support\Facades\Auth::id())
        ->where('state', '<>', \App\Models\Enums\PirepState::CANCELLED);

    if ($depSearch === '') {
        // The normal list: same reports and default order as phpVMS, just more per page.
        $pireps = $ownQuery->sortable(['submitted_at' => 'desc'])->paginate($perPage)->withQueryString();
    } else {
        $ownQuery->where('dpt_airport_id', $depSearch);

        // phpVMS's own sorter writes a default sort (submitted_at) into the request,
        // so read the address the pilot actually used: only a column he clicked
        // overrides A to Z, and only his own parameters are carried to page 2.
        parse_str((string) request()->server('QUERY_STRING'), $depRawQuery);
        $depUserSort = isset($depRawQuery['sort']);
        if ($depUserSort) {
            $ownQuery->sortable();
        } else {
            $ownQuery->orderBy('arr_airport_id')->orderByDesc('submitted_at');
            // The table builds its page links from the request, so drop the injected
            // default there too - otherwise page 2 would come back in date order.
            request()->query->remove('sort');
            request()->query->remove('direction');
        }

        $pireps = $ownQuery->paginate($perPage)
            ->appends(array_intersect_key($depRawQuery, array_flip(['dep', 'sort', 'direction'])));
        $depTotal = $pireps->total();
    }
@endphp

@section('content')
  <div class="row">
    <div class="col-md-12">
      <h2>{{ trans_choice('pireps.pilotreport', 2) }}</h2>
      @include('flash::message')

      <form method="get" action="{{ route('frontend.pireps.index') }}" class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <label for="dep" class="fw-semibold me-1">Departure airport</label>
        <div class="d-flex gap-2 flex-grow-1 flex-sm-grow-0" style="min-width: 0;">
          <input type="text" id="dep" name="dep" value="{{ $depSearch }}" maxlength="5"
                 class="form-control text-uppercase flex-grow-1" style="min-width: 0; max-width: 220px;"
                 placeholder="ICAO, e.g. KDEN" autocomplete="off" autocapitalize="characters" spellcheck="false">
          <button type="submit" class="btn btn-breeze text-nowrap"><i class="bi bi-search"></i> Search</button>
          @if ($depSearch !== '')
            <a href="{{ route('frontend.pireps.index') }}" class="btn btn-outline-secondary text-nowrap">Clear</a>
          @endif
        </div>
      </form>

      @if ($depSearch !== '')
        <p class="text-body-secondary mb-2">
          @if ($depTotal > 0)
            {{ number_format($depTotal) }} {{ $depTotal === 1 ? 'flight' : 'flights' }} from <strong>{{ $depSearch }}</strong>{{ $depUserSort ? '' : ', sorted by arrival airport' }}.
          @else
            You have no flight reports departing <strong>{{ $depSearch }}</strong>.
          @endif
        </p>
      @endif

      @if ($depSearch === '' || $depTotal > 0)
        @include('pireps.table')
      @endif
    </div>
  </div>

@endsection
