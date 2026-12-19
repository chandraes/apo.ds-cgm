@extends('layouts.app')
@section('content')
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-12 text-center">
            <h1><u>GROUP NOTIFIKASI</u></h1>
        </div>
    </div>
    <div class="flex-row justify-content-between mt-3">
        <div class="col-md-6">
            <table class="table" id="data-table">
                <tr>
                    <td><a href="{{route('home')}}"><img src="{{asset('images/dashboard.svg')}}" alt="dashboard"
                                width="30"> Dashboard</a></td>
                    <td><a href="{{route('pengaturan')}}"><img src="{{asset('images/pengaturan.svg')}}" alt="dokumen" width="30">
                            Pengaturan</a></td>
                </tr>
            </table>
        </div>
    </div>
</div>
{{-- if error has any --}}
@if ($errors->any())
<div class="container">
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <strong>Whoops!</strong> Ada kesalahan saat input data, yaitu:
        <ul>
            @foreach ($errors->all() as $error)
            <li><strong>{{ $error }}</strong></li>
            @endforeach
        </ul>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
</div>
@endif
@include('swal')
@include('pengaturan.wa.edit')
@include('pengaturan.wa.telegram')
<div class="container mt-5 table-responsive">
    <table class="table table-bordered table-hover" id="data">
        <thead class="table-success">
            <tr>
                <th class="text-center align-middle" style="width: 5%">NO</th>
                <th class="text-center align-middle">UNTUK</th>
                <th class="text-center align-middle">MODE</th>
                <th class="text-center align-middle">GROUP WHATSAPP</th>
                <th class="text-center align-middle">GROUP TELEGRAM</th>
                <th class="text-center align-middle">ACT</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($data as $d)
            <tr>
                <td class="text-center align-middle">{{$loop->iteration}}</td>
                <td class="text-center align-middle">{{strtoupper($d->untuk)}}</td>
                <td class="text-center align-middle">{{\App\Models\GroupWa::MODES[$d->notification_mode] ?? $d->notification_mode}}</td>
                <td class="text-center align-middle">{{$d->group_id}}</td>
                <td class="text-center align-middle">
                    @if ($d->telegram_chat_id)
                    <div>{{$d->telegram_title}}</div>
                    <small class="text-muted">{{$d->telegram_chat_id}}</small>
                    @else
                    -
                    @endif
                </td>
                <td class="text-center align-middle">
                    <div class="d-flex justify-content-center flex-wrap gap-2">
                        <button type="button" class="btn btn-primary" data-bs-toggle="modal"
                            data-bs-target="#editWa" onclick="editWa({{$d}}, {{$d->id}})" title="Ubah grup WhatsApp"><i
                                class="fa fa-whatsapp"></i> WA</button>
                        <button type="button" class="btn btn-info text-white" data-bs-toggle="modal"
                            data-bs-target="#editTelegram" title="Ubah mode dan grup Telegram"
                            onclick="editTelegram(@js(['id' => $d->id, 'untuk' => strtoupper($d->untuk), 'mode' => $d->notification_mode, 'chat' => (string) $d->telegram_chat_id, 'title' => $d->telegram_title]))"><i
                                class="fa fa-telegram"></i> Telegram</button>
                        @if ($d->telegram_chat_id)
                        <form action="{{route('pengaturan.wa.telegram-test', $d->id)}}" method="post" class="telegram-test-form"
                            data-untuk="{{strtoupper($d->untuk)}}" data-title="{{$d->telegram_title}}">
                            @csrf
                            <button type="submit" class="btn btn-outline-success" title="Kirim pesan uji ke grup Telegram"><i
                                    class="fa fa-paper-plane"></i> Uji</button>
                        </form>
                        @endif
                    </div>

                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>

@endsection
@push('css')
<link href="{{asset('assets/css/dt.min.css')}}" rel="stylesheet">
<link href="{{asset('assets/css/select2.css')}}" rel="stylesheet">
@endpush
@push('js')
<script src="{{asset('assets/js/cleave.min.js')}}"></script>
<script src="{{asset('assets/js/dt5.min.js')}}"></script>
<script src="{{asset('assets/plugins/select2/select2.full.min.js')}}"></script>
<script>

    function funSelect(){
        var obj = document.getElementById("edit_nama_group");
        var text = obj.options[obj.selectedIndex].text;
        document.getElementById('group_id').value = text;
    }


    function editWa(data, id) {
        document.getElementById('edit_untuk').value = data.untuk.toUpperCase();

        // ajax get_group_wa
        $.ajax({
            url: "{{ route('pengaturan.wa.get-group-wa') }}",
            type: 'get',
            dataType: 'json',
            beforeSend: function() {
                // Show loading animation
                $('#spinner').show();
                // hide modal editForm
                // $('#editForm').modal('hide');
            },
            success: function (response) {

                // empty edit_nama_group
                $("#edit_nama_group").empty();
                $("#edit_nama_group").append('<option value="">Pilih Group</option>');
                var len = 0;
                if (response != null) {
                    len = response.length;
                }
                if (len > 0) {
                    // Read data and create <option >
                    for (var i = 0; i < len; i++) {
                        var name = response[i]['id'];
                        var group = response[i]['name'];
                        var option = "<option value='" + name + "'>" + group + "</option>";
                        $("#edit_nama_group").append(option);
                        document.getElementById('group_id').value = group;
                    }
                }

                // Update the form's action URL with the correct ID
                document.getElementById('editForm').action = '/pengaturan/wa/' + id + '/update';

            },
            complete: function() {
                // Hide loading animation
                $('#spinner').hide();
            }
        });
    }

    function editTelegram(group) {
        document.getElementById('telegramForm').action = '/pengaturan/wa/' + group.id + '/telegram';
        document.getElementById('telegram_untuk').value = group.untuk;
        $('#notification_mode').val(group.mode).trigger('change');
        document.getElementById('telegram_chat_id').value = group.chat;
        $('#telegram_recent').empty().append(new Option('Pilih grup yang baru berinteraksi dengan bot', ''));
        document.getElementById('telegram_hint').textContent = group.title ? 'Grup saat ini: ' + group.title : '';
    }

    $('#notification_mode, #telegram_recent').select2({dropdownParent: $('#editTelegram'), width: '100%'});

    $('#telegram_recent').on('change', function () {
        if (this.value) {
            document.getElementById('telegram_chat_id').value = this.value;
        }
    });

    $('#telegramSearch').on('click', function () {
        const button = $(this).prop('disabled', true);
        $.getJSON("{{ route('pengaturan.wa.telegram-groups') }}")
            .done(function (groups) {
                const select = $('#telegram_recent').empty().append(new Option(groups.length ? 'Pilih grup' : 'Tidak ada grup baru. Kirim pesan di grup lalu cari lagi.', ''));
                groups.forEach((group) => select.append(new Option(group.title + ' (' + group.id + ')', group.id)));
                select.trigger('change');
            })
            .fail(function (xhr) {
                Swal.fire({icon: 'error', titleText: 'Gagal mencari grup', text: xhr.responseJSON?.message ?? 'Coba lagi atau isi Chat ID secara manual.'});
            })
            .always(() => button.prop('disabled', false));
    });

    $('#telegramForm').submit(function (e) {
        e.preventDefault();
        if (this.dataset.sending) {
            return;
        }
        Swal.fire({
            title: 'Simpan pengaturan Telegram?',
            text: 'Grup ' + document.getElementById('telegram_untuk').value + ' akan memakai mode ' + $('#notification_mode option:selected').text() + '.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#3085d6',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'Ya, simpan!',
            cancelButtonText: 'Batal'
        }).then((result) => {
            if (result.isConfirmed) {
                this.dataset.sending = '1';
                $('#spinner').show();
                this.submit();
            }
        });
    });

    $('.telegram-test-form').submit(function (e) {
        e.preventDefault();
        if (this.dataset.sending) {
            return;
        }
        Swal.fire({
            title: 'Kirim pesan uji?',
            text: 'Pesan uji tanpa data transaksi akan dikirim ke grup Telegram ' + this.dataset.title + ' (' + this.dataset.untuk + ').',
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#3085d6',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'Ya, kirim',
            cancelButtonText: 'Batal'
        }).then((result) => {
            if (result.isConfirmed) {
                this.dataset.sending = '1';
                $('#spinner').show();
                this.submit();
            }
        });
    });

    $('#data').DataTable({
        paging: false,
        scrollCollapse: true,
        scrollY: "550px",
    });

    $('#editForm').submit(function(e){
            e.preventDefault();
            Swal.fire({
                title: 'Apakah data sudah benar?',
                text: "Pastikan data sudah benar sebelum disimpan!",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Ya, simpan!'
                }).then((result) => {
                if (result.isConfirmed) {
                    $('#spinner').show();
                    this.submit();
                }
            })
        });

</script>
@endpush
