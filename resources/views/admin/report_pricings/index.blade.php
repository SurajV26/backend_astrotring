@extends('layouts.master')

@section('title', 'Report Pricing')

@section('content')
    <div class="row">
        <div class="col-12">
            <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                <h4 class="mb-sm-0 font-size-18">Report Pricing</h4>
                <a href="{{ route('admin.report_pricings.create.index') }}"
                    data-href="{{ route('admin.report_pricings.create.index') }}"
                    data-target="#lgRemoteModal"
                    class="btn btn-soft-info open-remote-modal">
                    <i class="fas fa-plus" aria-hidden="true"></i> Add Pricing
                </a>
            </div>
        </div>
    </div>

    <div class="card border">
        <div class="card-body">
            <table id="report-pricings-table" class="table table-bordered dt-responsive nowrap w-100">
                <thead>
                    <tr>
                        <th>Report Name</th>
                        <th>Slug</th>
                        <th>Price</th>
                        <th>Status</th>
                        <th class="text-center">Action</th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>
@endsection

@section('script')
    <script>
        $(function () {
            const table = $('#report-pricings-table').DataTable({
                processing: true,
                serverSide: true,
                ajax: @json(route('admin.report_pricings.list')),
                order: [[0, 'asc']],
                columns: [
                    { data: 'name', name: 'name', responsivePriority: 1, render: $.fn.dataTable.render.text() },
                    { data: 'slug', name: 'slug', render: $.fn.dataTable.render.text() },
                    { data: 'price', name: 'price', render: value => new Intl.NumberFormat('en-IN', {style:'currency', currency:'INR'}).format(Number(value)) },
                    { data: 'status', name: 'status', render: value => Number(value) === 1 ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Inactive</span>' },
                    { data: 'action', orderable: false, searchable: false, className: 'text-center', responsivePriority: 2 }
                ]
            });

            const modal = $('#lgRemoteModal');
            modal.on('input', '.report-pricing-form [name="name"]', function () {
                const form = this.form;
                const slug = form.elements.namedItem('slug');
                if (slug.dataset.manual === 'true') return;
                slug.value = this.value.toLowerCase().trim().replace(/[^a-z0-9\s-]/g, '').replace(/\s+/g, '-').replace(/-+/g, '-').replace(/^-|-$/g, '');
            });
            modal.on('input', '.report-pricing-form [name="slug"]', function () {
                this.dataset.manual = 'true';
            });

            modal.on('submit', '.report-pricing-form', function (event) {
                event.preventDefault();
                const form = this;
                if (!form.reportValidity()) return;
                const button = $(form).find('[type="submit"]');
                if (button.prop('disabled')) return;
                button.prop('disabled', true);
                $(form).find('.is-invalid').removeClass('is-invalid').removeAttr('aria-invalid');
                $(form).find('.invalid-feedback').text('');
                $(form).find('[role="alert"]').addClass('d-none').text('');

                $.ajax({
                    url: form.action,
                    method: 'POST',
                    data: $(form).serialize(),
                    dataType: 'json'
                }).done(function (response) {
                    table.ajax.reload(null, false);
                    modal.one('hidden.bs.modal', () => showToastr('success', response.message)).modal('hide');
                }).fail(function (xhr) {
                    if (xhr.status === 422 && xhr.responseJSON?.errors) {
                        Object.entries(xhr.responseJSON.errors).forEach(function ([name, messages]) {
                            const field = form.elements.namedItem(name);
                            if (!field) return;
                            $(field).addClass('is-invalid').attr('aria-invalid', 'true');
                            $(form).find('[data-error-for="' + name + '"]').text(messages[0]);
                        });
                        $(form).find('.is-invalid').first().trigger('focus');
                    } else {
                        $(form).find('[role="alert"]').removeClass('d-none').text(
                            xhr.status === 419 ? 'Session expired. Reload and try again.' : 'Could not save pricing. Please try again.'
                        );
                    }
                }).always(() => button.prop('disabled', false));
            });

            $('#report-pricings-table').on('click', '.delete-report-pricing', function () {
                const button = $(this);
                Swal.fire({
                    title: 'Delete report pricing?',
                    text: button.data('name') + ' will be removed.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Delete'
                }).then(result => {
                    if (!result.isConfirmed) return;
                    $.post(button.data('href'), { _token: @json(csrf_token()) })
                        .done(response => {
                            table.ajax.reload(null, false);
                            showToastr('success', response.message);
                        })
                        .fail(() => showToastr('error', 'Could not delete pricing. Please try again.'));
                });
            });
        });
    </script>
@endsection
