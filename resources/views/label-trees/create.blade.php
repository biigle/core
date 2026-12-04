@extends('app')

@section('title', 'Create new label tree')

@section('content')
<div class="container">
    <div class="col-sm-8 col-sm-offset-2 col-lg-6 col-lg-offset-3">
        <h2>
            <span class="pull-right">
                @unless($project || $upstreamLabelTree)
                    <a href="{{route('label-tree-import-index')}}" class="btn btn-default" title="Import a downloaded label tree"><i class="fa fa-upload"></i> Import</a>
                @endunless
                @mixin('newLabelTreeButtons')
            </span>
            @if ($project)
                New label tree for {{$project->name}}
            @else
                New label tree
            @endif
        </h2>
        @if ($upstreamLabelTree)
            <p>
                The new label tree will be forked from <a href="{{route('label-trees', $upstreamLabelTree->id)}}">@if($upstreamLabelTree->icon_name)<i class="fa fa-{{$upstreamLabelTree->icon_name}}" aria-hidden="true"></i> @endif{{$upstreamLabelTree->versionedName}}</a>.
            </p>
        @endif
        <form class="clearfix" role="form" method="POST" action="{{ url('api/v1/label-trees') }}">
            <div class="form-group{{ $errors->has('name') || $errors->has('icon_name') ? ' has-error' : '' }}">
                <label for="name">Name</label>
                <div class="label-tree-name-row">
                    <details class="label-tree-icon-picker" id="create-label-tree-icon-picker">
                        <summary class="label-tree-icon-picker__button btn btn-default">
                            <i class="fa {{ $selectedIconName ? 'fa-'.$selectedIconName : 'fa-icons' }}" aria-hidden="true"></i>
                            <span>{{ $selectedIconName ? ucfirst(str_replace('-', ' ', $selectedIconName)) : 'Choose icon' }}</span>
                        </summary>
                        <ul class="dropdown-menu label-tree-icon-picker__menu">
                            @foreach($iconOptions as $icon)
                                <li>
                                    <button type="button" class="label-tree-icon-picker__option{{ $selectedIconName === $icon ? ' is-selected' : '' }}" data-icon-name="{{$icon}}" aria-pressed="{{ $selectedIconName === $icon ? 'true' : 'false' }}">
                                        <i class="fa fa-{{$icon}}" aria-hidden="true"></i>
                                        {{ucfirst(str_replace('-', ' ', $icon))}}
                                    </button>
                                </li>
                            @endforeach
                            <li class="label-tree-icon-picker__notice hidden" id="icon-availability-checking" hidden>Checking icon availability...</li>
                            <li class="label-tree-icon-picker__notice{{ count($availableIcons) > 0 ? ' hidden' : '' }}" id="icon-availability-message" @if(count($availableIcons) > 0) hidden @endif>No unused icons remain for this name. Choose a different name for the label tree.</li>
                            <li class="label-tree-icon-picker__notice hidden" id="icon-availability-conflict" hidden>The selected icon is already used for this name. Choose another icon.</li>
                            <li class="label-tree-icon-picker__notice hidden" id="icon-availability-error" hidden>Could not check icon availability. You can still select an icon; it will be validated when you create the label tree.</li>
                        </ul>
                    </details>
                    <input type="hidden" name="icon_name" value="{{$selectedIconName ?? ''}}">
                    <input type="text" class="form-control" name="name" id="name" value="{{ old('name', $upstreamLabelTree ? $upstreamLabelTree->name : '') }}" autofocus required>
                </div>
                @if($errors->has('name'))
                    <span class="help-block">{{ $errors->first('name') }}</span>
                @endif
                @if($errors->has('icon_name'))
                    <span class="help-block">{{ $errors->first('icon_name') }}</span>
                @endif
            </div>

            <div class="form-group{{ $errors->has('visibility') ? ' has-error' : '' }}">
                <label for="visibility">Visibility</label>
                <select class="form-control" name="visibility" required>
                    @foreach($visibilities as $visibility)
                        <option value="{{$visibility->value}}" @selected($selectedVisibility === $visibility->value)>{{$visibility->label()}}</option>
                    @endforeach
                </select>
                @if($errors->has('visibility'))
                    <span class="help-block">{{ $errors->first('visibility') }}</span>
                @endif
            </div>

            <div class="form-group{{ $errors->has('description') ? ' has-error' : '' }}">
                <label for="description">Description (optional)</label>
                <input class="form-control" type="text" name="description" id="description" value="{{ old('description', $upstreamLabelTree ? $upstreamLabelTree->description : '') }}">
                @if($errors->has('description'))
                    <span class="help-block">{{ $errors->first('description') }}</span>
                @endif
            </div>

            @if ($project)
                <div class="form-group{{ $errors->has('project_id') ? ' has-error' : '' }}">
                    <label for="project_name">Project</label>
                    <input class="form-control" type="text" id="project_name" value="{{ $project->name }} (#{{ $project->id }})" tabindex="-1" readonly>
                    <input class="form-control" type="hidden" name="project_id" id="project_id" value="{{ $project->id }}">
                    @if($errors->has('project_id'))
                        <span class="help-block">{{ $errors->first('project_id') }}</span>
                    @endif
                </div>
            @endif
            <input type="hidden" name="_token" value="{{ csrf_token() }}">
            @if ($upstreamLabelTree)
                <input class="form-control" type="hidden" name="upstream_label_tree_id" id="upstream_label_tree_id" value="{{ $upstreamLabelTree->id }}">
                <input type="submit" class="btn btn-success pull-right" value="Create fork">
            @else
                <input type="submit" class="btn btn-success pull-right" value="Create">
            @endif
            <a href="{{ URL::previous() }}" class="btn btn-link">Cancel</a>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script type="module">
    const picker = document.getElementById('create-label-tree-icon-picker');
    const previewIcon = picker.querySelector('summary i');
    const previewName = picker.querySelector('summary span');
    const nameInput = document.getElementById('name');
    const form = picker.closest('form');
    const iconOptions = [...picker.querySelectorAll('button[data-icon-name]')];
    const selectedIconInput = form.querySelector('input[name="icon_name"]');
    const submitButton = form.querySelector('input[type="submit"]');
    const availabilityChecking = document.getElementById('icon-availability-checking');
    const availabilityMessage = document.getElementById('icon-availability-message');
    const availabilityConflict = document.getElementById('icon-availability-conflict');
    const availabilityError = document.getElementById('icon-availability-error');
    const availableIcons = @json($availableIcons);
    const upstreamLabelTreeId = @json($upstreamLabelTree?->id);
    let unavailableIcons = iconOptions.map((option) => option.dataset.iconName).filter((icon) => !availableIcons.includes(icon));
    let requestId = 0;
    let debounceTimeout;
    let checkingIcons = false;

    const setMessageVisible = (element, visible) => {
        element.hidden = !visible;
        element.classList.toggle('hidden', !visible);
    };

    const updateIconOptions = (loading) => {
        checkingIcons = loading;
        iconOptions.forEach((option) => {
            const unavailable = unavailableIcons.includes(option.dataset.iconName);
            option.disabled = unavailable;
            option.setAttribute('aria-disabled', unavailable);
        });
        setMessageVisible(availabilityChecking, false);
        setMessageVisible(availabilityMessage, !loading && unavailableIcons.length === iconOptions.length);
        const selectedIcon = selectedIconInput.value;
        setMessageVisible(availabilityConflict, !loading && unavailableIcons.length < iconOptions.length && unavailableIcons.includes(selectedIcon));
        setMessageVisible(availabilityError, false);
        submitButton.disabled = !loading && unavailableIcons.includes(selectedIcon);
    };

    const fetchIconOptions = () => {
        const currentRequestId = ++requestId;
        updateIconOptions(true);

        const params = new URLSearchParams({name: nameInput.value});
        if (upstreamLabelTreeId) {
            params.set('upstream_label_tree_id', upstreamLabelTreeId);
        }

        fetch(`{{ url('api/v1/label-trees/icon-availability') }}?${params}`, {
            headers: {'Accept': 'application/json'},
            credentials: 'same-origin',
        })
            .then((response) => {
                if (!response.ok) {
                    throw new Error('Icon availability request failed');
                }
                return response.json();
            })
            .then((result) => {
                if (currentRequestId !== requestId) {
                    return;
                }
                unavailableIcons = result.unavailable;
                updateIconOptions(false);
            })
            .catch(() => {
                if (currentRequestId !== requestId) {
                    return;
                }
                checkingIcons = false;
                unavailableIcons = [];
                updateIconOptions(false);
                setMessageVisible(availabilityError, true);
            });
    };

    const scheduleIconOptions = () => {
        clearTimeout(debounceTimeout);
        requestId++;
        unavailableIcons = [];
        updateIconOptions(true);
        debounceTimeout = setTimeout(fetchIconOptions, 250);
    };

    nameInput.addEventListener('input', scheduleIconOptions);
    picker.addEventListener('toggle', () => {
        if (picker.open) {
            clearTimeout(debounceTimeout);
            fetchIconOptions();
        }
    });

    form.addEventListener('submit', (event) => {
        if (!checkingIcons && unavailableIcons.includes(selectedIconInput.value)) {
            event.preventDefault();
            setMessageVisible(availabilityMessage, unavailableIcons.length === iconOptions.length);
            setMessageVisible(availabilityConflict, unavailableIcons.length < iconOptions.length);
        }
    });

    updateIconOptions(false);

    picker.addEventListener('focusout', (event) => {
        if (picker.contains(event.relatedTarget)) {
            return;
        }

        setTimeout(() => {
            if (!picker.contains(document.activeElement)) {
                picker.open = false;
            }
        });
    });

    document.addEventListener('pointerdown', (event) => {
        if (picker.open && !picker.contains(event.target)) {
            picker.open = false;
        }
    });

    picker.addEventListener('keydown', (event) => {
        if (!picker.open || event.key.length !== 1 || event.ctrlKey || event.metaKey || event.altKey) {
            return;
        }

        event.preventDefault();
        picker.open = false;
        nameInput.focus();
        nameInput.setRangeText(event.key, nameInput.selectionStart, nameInput.selectionEnd, 'end');
        nameInput.dispatchEvent(new Event('input', {bubbles: true}));
    });

    picker.addEventListener('click', (event) => {
        const option = event.target.closest('button[data-icon-name]');

        if (!option || option.disabled) {
            return;
        }

        const iconName = option.dataset.iconName;
        selectedIconInput.value = iconName;
        iconOptions.forEach((iconOption) => {
            const selected = iconOption === option;
            iconOption.classList.toggle('is-selected', selected);
            iconOption.setAttribute('aria-pressed', selected);
        });
        previewIcon.className = `fa fa-${iconName}`;
        previewName.textContent = iconName.replaceAll('-', ' ').replace(/^./, (letter) => letter.toUpperCase());
        updateIconOptions(checkingIcons);
        picker.open = false;
    });
</script>
@endpush
