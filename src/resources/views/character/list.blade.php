@extends('web::layouts.grids.12')

@section('title', trans_choice('web::seat.character', 2))
@section('page_header', trans_choice('web::seat.character', 2))

@section('full')

  <div class="card card-default">

    <div class="card-header">
      <h3 class="card-title">{{ trans_choice('web::seat.character', 2) }}</h3>
      @if($show_toggle)
        <div class="card-tools btn-group btn-group-sm" id="character-toggle">
          <button type="button" class="btn btn-light active" data-mine="0">{{ trans('web::seat.all_char') }}</button>
          <button type="button" class="btn btn-light" data-mine="1">{{ trans('web::seat.my_characters') }}</button>
        </div>
      @endif
    </div>
    <div class="card-body">
      {{ $dataTable->table() }}
    </div>

  </div>

@stop

@push('javascript')

  {{ $dataTable->scripts() }}

  @include('web::includes.javascript.id-to-name')

  <script>
    $('#character-toggle button').on('click', function () {
      $(this).addClass('active').siblings().removeClass('active');
      window.LaravelDataTables['dataTableBuilder'].ajax.reload();
    });
  </script>

@endpush
