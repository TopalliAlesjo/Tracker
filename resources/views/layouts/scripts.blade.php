{{-- layout_body_javascript() --}}
@php($v = fn (string $path) => asset($path).'?v='.filemtime(public_path($path)))
@php($nonce = \Illuminate\Support\Facades\Vite::cspNonce())
<script nonce="{{ $nonce }}" src="{{ $v('ui/js/bootstrap-3.4.1.min.js') }}"></script>
<script nonce="{{ $nonce }}" src="{{ $v('ui/js/list-2.3.1.min.js') }}"></script>
<script nonce="{{ $nonce }}" src="{{ $v('ui/js/ace.min.js') }}"></script>
<script nonce="{{ $nonce }}" src="{{ $v('ui/js/vendor/select2/select2.full.min.js') }}"></script>
<script nonce="{{ $nonce }}" src="{{ $v('ui/js/moment-with-locales-2.29.4.min.js') }}"></script>
<script nonce="{{ $nonce }}" src="{{ $v('ui/js/bootstrap-datetimepicker-4.17.49.min.js') }}"></script>
<script nonce="{{ $nonce }}" src="{{ $v('ui/js/dropzone-5.5.0.min.js') }}"></script>
<script nonce="{{ $nonce }}" src="{{ $v('ui/js/datetimepicker-proxy.js') }}"></script>
<script nonce="{{ $nonce }}" src="{{ $v('ui/js/dropzone-proxy.js') }}"></script>
<script nonce="{{ $nonce }}" src="{{ $v('ui/js/modern-ui.js') }}"></script>
<script nonce="{{ $nonce }}" src="{{ $v('js/tracker.js') }}"></script>
<script nonce="{{ $nonce }}" src="{{ $v('js/app.js') }}"></script>
<script nonce="{{ $nonce }}" src="{{ $v('js/mentions.js') }}"></script>
@livewireScripts(['nonce' => $nonce])
