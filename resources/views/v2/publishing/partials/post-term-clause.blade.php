{{--
    The post-term termination clause. Legal copy: one whole-sentence key so each
    language orders it freely; :months and :term are filled with bold text and
    every part is escaped. Kept on one line: whitespace before ")" would show.
    Mirrors resources/react/publishing/components/publishing/PostTermClause.tsx.
--}}
@php
    $clauseParts = preg_split('/(:months|:term)/', __('If the Author/Composer intends to terminate the management service of the Song Work before the expiration of the Agreement Term, such termination shall become effective :months after the termination request submitted by the Author/Composer has been approved by the Parties. During that period, the Song Work remains under Soundfresh\'s management and the Parties remain bound by the provisions of the Agreement (:term applies)'), -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
@endphp
<i>@foreach ($clauseParts as $part)@if ($part === ':months')<strong>{{ __('twelve (12) months') }}</strong>@elseif ($part === ':term')<strong>{{ __('“Post-Term Period”') }}</strong>@endif{{ in_array($part, [':months', ':term'], true) ? '' : $part }}@endforeach</i>
