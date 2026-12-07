@extends('layouts.master')

@section('title', 'Wallet Recharge Bonus')

@section('style')
    <style>
        #data-table_wrapper .dataTables_length {
            position: static;
            float: none;
        }
    </style>
@endsection

@section('content')
    <div class="row">
        <div class="col-12">
            <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                <h4 class="mb-sm-0 font-size-18">Wallet Recharge Bonus</h4>

                <div class="page-title-right">
                    <a href="{{ route('admin.wallet_recharge_bonuses.create.index') }}"
                        data-href="{{ route('admin.wallet_recharge_bonuses.create.index') }}" data-target="#lgRemoteModal"
                        class="btn btn-soft-info waves-effect waves-light open-remote-modal">
                        <i class="fas fa-plus" aria-hidden="true"></i> Create
                    </a>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h4 class="card-title mb-0">Filter</h4>
                    <button id="reset-bonus-status" type="button" class="btn btn-light waves-effect waves-light">
                        <i class="fa fa-undo" aria-hidden="true"></i> Reset
                    </button>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <label for="bonus-status-filter" class="form-label fw-bold">Status</label>
                            <select id="bonus-status-filter" class="form-control select2-class2" data-placeholder="Choose Status">
                                <option value=""></option>
                                <option value="1">Active</option>
                                <option value="0">Inactive</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12">
            <div class="card border">
                <div class="card-body">
                    <table id="data-table" class="table table-bordered dt-responsive nowrap w-100">
                        <thead>
                            <tr>
                                <th>Recharge Amount</th>
                                <th>Bonus Rate</th>
                                <th>Bonus Credit</th>
                                <th>Total Wallet Credit</th>
                                <th>Status</th>
                                <th class="text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script')
    <script>
        $(function() {
            const statusFilter = $('#bonus-status-filter');
            const editUrl = @json(route('admin.wallet_recharge_bonuses.update.index', ['bonus' => '__id__']));
            const currency = new Intl.NumberFormat('en-IN', {
                style: 'currency',
                currency: 'INR'
            });
            const formatAmount = (amount) => currency.format(Number(amount));
            const appliedBonus = (row) => Number(row.is_active) === 1 ? Number(row.bonus_amount) : 0;

            const table = $('#data-table').DataTable({
                processing: true,
                serverSide: true,
                searching: false,
                order: [[0, 'asc']],
                ajax: {
                    url: @json(route('admin.wallet_recharge_bonuses.list')),
                    data: function(data) {
                        data.is_active = statusFilter.val();
                    }
                },
                columns: [
                    {
                        data: 'amount',
                        responsivePriority: 1,
                        render: formatAmount
                    },
                    {
                        data: 'bonus_percent',
                        responsivePriority: 3,
                        render: (percent) => Number(percent) + '%'
                    },
                    {
                        data: 'bonus_amount',
                        orderable: false,
                        render: (_bonus, _type, row) => formatAmount(appliedBonus(row))
                    },
                    {
                        data: null,
                        orderable: false,
                        render: (row) => formatAmount(Number(row.amount) + appliedBonus(row))
                    },
                    {
                        data: 'is_active',
                        render: (active) => Number(active) === 1 ?
                            '<span class="badge bg-success">Active</span>' :
                            '<span class="badge bg-secondary">Inactive</span>'
                    },
                    {
                        data: 'id',
                        className: 'text-center',
                        orderable: false,
                        responsivePriority: 2,
                        render: function(id) {
                            const url = editUrl.replace('__id__', encodeURIComponent(id));
                            return $('<a>', {
                                href: url,
                                'data-href': url,
                                'data-target': '#lgRemoteModal',
                                class: 'btn btn-soft-info btn-sm open-remote-modal',
                                'aria-label': 'Edit bonus rule',
                                title: 'Edit bonus rule'
                            }).append('<i class="bx bx-pencil font-size-16" aria-hidden="true"></i>').prop('outerHTML');
                        }
                    }
                ]
            });

            statusFilter.on('change', () => table.ajax.reload());

            $('#reset-bonus-status').on('click', function() {
                statusFilter.val('').trigger('change.select2');
                table.ajax.reload();
            });

            $('#lgRemoteModal').on('submit', '.wallet-bonus-form', function(event) {
                event.preventDefault();

                const form = this;
                const $form = $(form);
                const modal = $form.closest('.modal');
                const submit = $form.find('button[type="submit"]');
                const alert = $form.find('[role="alert"]');

                if (submit.prop('disabled')) {
                    return;
                }

                submit.prop('disabled', true);
                alert.addClass('d-none').empty();
                $form.find('.is-invalid').removeClass('is-invalid').removeAttr('aria-invalid');
                $form.find('.invalid-feedback').empty();

                $.ajax({
                    url: form.action,
                    method: 'POST',
                    dataType: 'json',
                    data: $form.serialize()
                }).done(function(response) {
                    table.ajax.reload(null, false);

                    const notify = () => showToastr('success', response.message);
                    if (modal.find('.wallet-bonus-form')[0] === form && modal.hasClass('show')) {
                        modal.one('hidden.bs.modal', notify).modal('hide');
                    } else {
                        notify();
                    }
                }).fail(function(xhr) {
                    const errors = xhr.responseJSON?.errors;

                    if (xhr.status === 422 && errors) {
                        Object.entries(errors).forEach(function([name, messages]) {
                            const field = form.elements.namedItem(name);
                            $(field).addClass('is-invalid').attr('aria-invalid', 'true')
                                .next('.invalid-feedback').text(messages[0]);
                        });
                        $form.find('.is-invalid').first().trigger('focus');
                        return;
                    }

                    const message = xhr.status === 419 ?
                        'Your session expired. Reload the page and try again.' :
                        'Could not save the bonus rule. Please try again.';
                    alert.removeClass('d-none').text(message);
                }).always(function() {
                    submit.prop('disabled', false);
                });
            });
        });
    </script>
@endsection
