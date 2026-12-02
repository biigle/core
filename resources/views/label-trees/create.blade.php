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
                                    <label class="label-tree-icon-picker__option">
                                        <input type="radio" name="icon_name" value="{{$icon}}" @checked($selectedIconName === $icon) required>
                                        <i class="fa fa-{{$icon}}" aria-hidden="true"></i>
                                        {{ucfirst(str_replace('-', ' ', $icon))}}
                                    </label>
                                </li>
                            @endforeach
                        </ul>
                    </details>
                    <input type="text" class="form-control" name="name" id="name" value="{{ old('name', $upstreamLabelTree ? $upstreamLabelTree->name : '') }}" autofocus required>
                </div>
                @if($errors->has('name'))
                    <span class="help-block">{{ $errors->first('name') }}</span>
                @endif
                @if(count($availableIcons) === 0)
                    <span class="help-block">No unused icons remain for this name. Choose a different name for the label tree.</span>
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

    picker.addEventListener('focusout', (event) => {
        if (!picker.contains(event.relatedTarget)) {
            picker.open = false;
        }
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

    picker.addEventListener('change', (event) => {
        if (event.target.name !== 'icon_name') {
            return;
        }

        previewIcon.className = `fa fa-${event.target.value}`;
        previewName.textContent = event.target.value.replaceAll('-', ' ').replace(/^./, (letter) => letter.toUpperCase());
        picker.open = false;
    });
</script>
@endpush
