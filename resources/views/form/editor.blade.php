<div class="{{$viewClass['form-group']}} {!! !$errors->has($errorKey) ? '' : 'has-error' !!}">

    <label for="{{$id}}" class="{{$viewClass['label']}} control-label">{{$label}}</label>

    <div class="{{$viewClass['field']}}">

        @include('admin::form.error')

        <la-editor>
            <textarea class="form-control {{$class}}" id="{{$id}}" name="{{$name}}" placeholder="{{ $placeholder }}" {!! $attributes !!}>{!! e(old($errorKey, $value)) !!}</textarea>
            <dialog class="editor-classes" aria-label="{{ __('CSS classes') }}">
                <label>
                    {{ __('Element') }}
                    <select class="form-control"></select>
                </label>
                <label>
                    {{ __('CSS classes') }}
                    <input class="form-control" type="text" placeholder="btn btn-primary" autocomplete="off" autofocus>
                </label>
                <div class="editor-suggestions"></div>
                <div class="text-right">
                    <button type="button" class="btn btn-default" data-cancel>{{ trans('admin.cancel') }}</button>
                    <button type="button" class="btn btn-primary" data-apply>{{ __('Apply') }}</button>
                </div>
            </dialog>
        </la-editor>

        @include('admin::form.help-block')

    </div>
</div>
