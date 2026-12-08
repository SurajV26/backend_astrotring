@extends('layouts.master')

@section('title', 'AI Astrologers')

@section('content')
    <div class="row">
        <div class="col-12">
            <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                <h4 class="mb-sm-0 font-size-18">AI Astrologers</h4>
                <div class="page-title-right">
                    @if ($admin->isSuperAdmin())
                        <a href="{{ route('admin.ai_astrologers.chat_settings.index') }}"
                            data-href="{{ route('admin.ai_astrologers.chat_settings.index') }}"
                            data-target="#lgRemoteModal" class="btn btn-dark waves-effect open-remote-modal">
                            <i class="bx bx-cog"></i> Chat Settings
                        </a>
                    @endif
                    <a href="{{ route('admin.ai_astrologers.create.index') }}"
                        data-href="{{ route('admin.ai_astrologers.create.index') }}" data-target="#lgRemoteModal"
                        class="btn btn-soft-info waves-effect waves-light open-remote-modal">
                        <i class="fas fa-plus"></i> Create
                    </a>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h4 class="card-title mb-0">Filter</h4>
            <button id="reset-filter-btn" type="button" class="btn btn-light">
                <i class="fa fa-undo"></i> Reset
            </button>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="astrologer-filter" class="form-label fw-bold">AI Astrologer Name</label>
                    <select id="astrologer-filter" class="form-control select2-class2"
                        data-placeholder="Search AI Astrologer by name">
                        <option value=""></option>
                        @foreach ($astrologers as $astrologer)
                            <option value="{{ $astrologer->id }}">{{ $astrologer->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label for="status-filter" class="form-label fw-bold">Status</label>
                    <select id="status-filter" class="form-control select2-class2" data-placeholder="Choose Status">
                        <option value=""></option>
                        <option value="1">Active</option>
                        <option value="0">Inactive</option>
                    </select>
                </div>
            </div>
        </div>
    </div>

    <div class="card border">
        <div class="card-body">
            <table id="data-table" class="table table-bordered dt-responsive nowrap w-100">
                <thead>
                    <tr>
                        <th>Image</th>
                        <th>Name</th>
                        <th>Expertises</th>
                        <th>Gender</th>
                        <th>Chat Price</th>
                        <th>Experience</th>
                        <th>Status</th>
                        <th class="text-center">Action</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
@endsection

@section('script')
    <script>
        $(function() {
            const astrologerFilter = $('#astrologer-filter');
            const statusFilter = $('#status-filter');
            const filters = astrologerFilter.add(statusFilter);
            const updateUrl = @json(route('admin.ai_astrologers.update.index', ['astrologer' => '__id__']));
            const placeholderImage = @json(asset('default-user.png'));

            $('#data-table')[0].addEventListener('error', function(event) {
                const image = event.target;
                if (image.matches('img[data-astrologer-image]') && image.src !== placeholderImage) {
                    image.src = placeholderImage;
                }
            }, true);

            const table = $('#data-table').DataTable({
                processing: true,
                serverSide: true,
                order: [],
                ajax: {
                    url: @json(route('admin.ai_astrologers.list')),
                    data: function(data) {
                        data.astrologer_id = astrologerFilter.val();
                        data.status = statusFilter.val();
                    }
                },
                columns: [{
                        data: 'image',
                        orderable: false,
                        searchable: false,
                        render: function(url) {
                            return $('<img>', {
                                src: url || placeholderImage,
                                alt: '',
                                'data-astrologer-image': '',
                                width: 40,
                                height: 40,
                                class: 'rounded'
                            }).css('object-fit', 'cover').prop('outerHTML');
                        }
                    },
                    {
                        data: 'name',
                        responsivePriority: 1
                    },
                    {
                        data: 'expertise_details',
                        defaultContent: '—',
                        className: 'text-wrap',
                        orderable: false,
                        searchable: false,
                        responsivePriority: 2
                    },
                    {
                        data: 'gender',
                        defaultContent: '—',
                        className: 'text-capitalize'
                    },
                    {
                        data: 'chat_price',
                        searchable: false
                    },
                    {
                        data: 'experience',
                        defaultContent: '—'
                    },
                    {
                        data: 'status',
                        searchable: false,
                        render: function(active) {
                            return active ?
                                '<span class="badge bg-success">Active</span>' :
                                '<span class="badge bg-secondary">Inactive</span>';
                        }
                    },
                    {
                        data: 'id',
                        orderable: false,
                        searchable: false,
                        className: 'text-center',
                        render: function(id) {
                            const url = updateUrl.replace('__id__', encodeURIComponent(id));

                            return $('<a>', {
                                href: url,
                                'data-href': url,
                                'data-target': '#lgRemoteModal',
                                class: 'btn btn-soft-info btn-sm waves-effect waves-light open-remote-modal',
                                'aria-label': 'Edit AI astrologer',
                                title: 'Edit AI astrologer'
                            }).append('<i class="bx bx-pencil font-size-16"></i>').prop(
                                'outerHTML');
                        }
                    }
                ]
            });

            filters.on('change', function() {
                table.ajax.reload();
            });

            $('#reset-filter-btn').on('click', function() {
                filters.val('').trigger('change.select2');
                table.ajax.reload();
            });

            $('#lgRemoteModal').on('submit', '.ai-astrologer-form', function(event) {
                event.preventDefault();

                const form = this;
                const modal = $(form).closest('.modal');
                const submitButton = $(form).find('button[type="submit"]');
                const formError = $(form).find('[role="alert"]');

                if (submitButton.prop('disabled')) {
                    return;
                }

                submitButton.prop('disabled', true);
                formError.addClass('d-none').text('');
                $(form).find('.is-invalid').removeClass('is-invalid');
                $(form).find('.invalid-feedback').remove();

                $.ajax({
                    url: form.action,
                    type: 'POST',
                    data: new FormData(form),
                    dataType: 'json',
                    processData: false,
                    contentType: false
                }).done(function(response) {
                    if (response.astrologer) {
                        const { id, name } = response.astrologer;
                        const options = astrologerFilter[0].options;
                        const option = Array.from(options).find(option => option.value === String(id));

                        if (option) {
                            option.replaceWith(new Option(name, id, false, option.selected));
                        } else {
                            astrologerFilter.append(new Option(name, id));
                        }
                        astrologerFilter.trigger('change.select2');
                        table.ajax.reload(null, false);
                    }

                    const notify = () => showToastr('success', response.message);
                    if (modal.find('.ai-astrologer-form')[0] === form && modal.hasClass('show')) {
                        modal.one('hidden.bs.modal', notify).modal('hide');
                    } else {
                        notify();
                    }
                }).fail(function(xhr) {
                    const errors = xhr.responseJSON?.errors;
                    if (xhr.status === 422 && errors) {
                        Object.entries(errors).forEach(function([name, messages]) {
                            const chartField = /^expertises\.\d+\.relevant_chart(?:\.\d+)?$/.test(name);
                            const fieldPath = chartField ? name.replace(/\.relevant_chart(?:\.\d+)?$/, '.relevant_chart') : name;
                            const fieldName = fieldPath.replace(/\.([^.]+)/g, '[$1]') + (chartField ? '[]' : '');
                            let field = $(form.elements.namedItem(fieldName));
                            if (field.is('[type="hidden"]')) {
                                field = field.closest('[data-expertise-row]').find('[data-expertise-name]');
                            }
                            if (!field.length) {
                                formError.removeClass('d-none').text(messages[0]);
                                return;
                            }

                            field.addClass('is-invalid');
                            const upload = field.closest('.dropify-wrapper');
                            const select2 = field.next('.select2-container');
                            const feedbackAnchor = upload.length ? upload : (select2.length ? select2 : field);
                            feedbackAnchor.after($('<div>', {
                                class: upload.length || select2.length ?
                                    'invalid-feedback d-block' :
                                    'invalid-feedback',
                                text: messages[0]
                            }));
                        });
                        $(form).find('.is-invalid').first().trigger('focus');
                        return;
                    }

                    const message = xhr.status === 419 ?
                        'Your session expired. Reload the page and try again.' :
                        'Could not save your changes. Please try again.';
                    formError.removeClass('d-none').text(message);
                }).always(function() {
                    submitButton.prop('disabled', false);
                });
            });
        });
    </script>
@endsection
