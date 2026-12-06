{{-- "Also show as an announcement" option, shared by create and edit. $broadcast is null when creating. --}}
@php
    $on = (bool) old('show_in_announcement', isset($broadcast) ? $broadcast->show_in_announcement : false);
    $start = old('announcement_start', isset($broadcast) && $broadcast->announcement_start ? $broadcast->announcement_start->format('Y-m-d') : '');
    $end = old('announcement_end', isset($broadcast) && $broadcast->announcement_end ? $broadcast->announcement_end->format('Y-m-d') : '');
@endphp
<div class="row mb-3">
    <div class="col-lg-12">
        <div class="card">
            <div class="card-header">
                <h6 class="card-title mb-0 fw-bold">{{ __('Show in Announcements') }}</h6>
            </div>
            <div class="card-body">
                <div class="form-check form-switch mb-2">
                    <input type="hidden" name="show_in_announcement" value="0">
                    <input class="form-check-input" type="checkbox" role="switch" id="show_in_announcement" name="show_in_announcement" value="1" @checked($on)>
                    <label class="form-check-label fw-bold" for="show_in_announcement">{{ __('Also show this message as an announcement') }}</label>
                </div>
                <div class="form-text mb-3">{{ __('The announcement is created when the broadcast is sent and appears on the Overview page of every user during the dates below.') }}</div>
                <div class="row" id="announcement-dates" @if (! $on) hidden @endif>
                    <div class="col-md-6 mb-3 mb-md-0">
                        <label for="announcement_start" class="form-label">{{ __('Start Date') }} <span class="text-danger">*</span></label>
                        <input type="date" class="form-control @error('announcement_start') is-invalid @enderror" id="announcement_start" name="announcement_start" value="{{ $start }}" @required($on)>
                        @error('announcement_start') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-6">
                        <label for="announcement_end" class="form-label">{{ __('End Date') }} <span class="text-danger">*</span></label>
                        <input type="date" class="form-control @error('announcement_end') is-invalid @enderror" id="announcement_end" name="announcement_end" value="{{ $end }}" @required($on)>
                        @error('announcement_end') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
    (function () {
        var toggle = document.getElementById('show_in_announcement'), box = document.getElementById('announcement-dates');
        var start = document.getElementById('announcement_start'), end = document.getElementById('announcement_end');
        function sync() {
            box.hidden = !toggle.checked; start.required = end.required = toggle.checked;
            if (toggle.checked && !start.value) start.value = new Date().toISOString().slice(0, 10);
        }
        start.addEventListener('change', function () { end.min = start.value; });
        toggle.addEventListener('change', sync); end.min = start.value;
    })();
</script>
