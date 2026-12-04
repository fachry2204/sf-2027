<!--plugins-->
<script src="{{ URL::asset('build/js/jquery.min.js') }}"></script>
<!--bootstrap js-->
<script src="{{ URL::asset('build/js/bootstrap.bundle.min.js') }}"></script>
<!--required scripts-->
<script src="{{ URL::asset('build/plugins/perfect-scrollbar/js/perfect-scrollbar.js') }}"></script>
<script src="{{ URL::asset('build/plugins/metismenu/metisMenu.min.js') }}"></script>
<script src="{{ URL::asset('build/plugins/simplebar/js/simplebar.min.js') }}"></script>
<script src="{{ URL::asset('build/js/functions.js') }}"></script>

@unless (Route::is('login') || Route::is('register'))
<!-- Script Webchat -->
<script>
  window.REPLY_WIDGET_ID = "8b08ed73-dae4-4f21-9798-780c1a2bef91";
</script>
<script src="https://app.cloudchat.id/widget.js" async></script>
<!-- End Webchat -->
@endunless

@stack('script')
@if (app()->getLocale() === 'id')
<script>
  // After the page's scripts have loaded DataTables, before their ready handlers build the tables.
  (function () {
    var text = { sLengthMenu: 'Tampilkan _MENU_ data', sSearch: 'Cari:', sEmptyTable: 'Belum ada data', sZeroRecords: 'Data tidak ditemukan',
      sInfo: 'Menampilkan _START_ sampai _END_ dari _TOTAL_ data', sInfoEmpty: 'Menampilkan 0 data', sInfoFiltered: '(disaring dari _MAX_ data)',
      sProcessing: 'Memproses...', sLoadingRecords: 'Memuat...',
      oPaginate: { sFirst: 'Awal', sPrevious: 'Sebelumnya', sNext: 'Berikutnya', sLast: 'Akhir' } };
    if (window.jQuery && jQuery.fn.dataTable) jQuery.extend(true, jQuery.fn.dataTable.defaults, { oLanguage: text });
    jQuery(document).on('preInit.dt', function (event, settings) { jQuery.extend(true, settings.oLanguage, text); });
  })();
</script>
@endif
