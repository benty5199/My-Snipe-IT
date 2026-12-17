@extends('layouts/default')

{{-- Page title --}}
@section('title')
    {{ trans('admin/settings/general.navigation_title') }}
    @parent
@stop

{{-- Page content --}}
@section('content')

    <form method="POST" action="{{ route('settings.navigation.save') }}" autocomplete="off" class="form-horizontal" role="form" id="create-form">
        {{ csrf_field() }}

        <div class="row">
            <div class="col-sm-10 col-sm-offset-1 col-md-8 col-md-offset-2">

                <div class="panel box box-default">
                    <div class="box-header with-border">
                        <h2 class="box-title">
                            <x-icon type="nav-toggle"/> {{ trans('admin/settings/general.navigation') }}
                        </h2>
                    </div>

                    <div class="box-body">
                        <div class="col-md-12">
                            <p class="help-block">
                                {{ trans('admin/settings/general.navigation_help') }}
                            </p>
                        </div>

                        <style>
                            /* AdminLTE/Bootstrap 3 positions the checkbox absolutely
                               inside the label, which makes the box overlap the text
                               on this page. Use a static inline-flex row instead so
                               the box and label text can never collide.
                               The list is rendered in two columns, so the type and
                               row spacing are tightened to keep each column compact. */
                            .nav-visibility-list .checkbox {
                                padding-left: 0;
                                margin: 6px 0;
                                font-size: 13px;
                                line-height: 1.45;
                            }

                            .nav-visibility-list .checkbox:first-child {
                                margin-top: 0;
                            }

                            .nav-visibility-list .checkbox label {
                                padding-left: 0;
                                margin-bottom: 0;
                                font-weight: normal;
                                display: inline-flex;
                                align-items: center;
                                cursor: pointer;
                            }

                            .nav-visibility-list .checkbox input[type="checkbox"] {
                                position: static;
                                float: none;
                                margin: 0 8px 0 0;
                            }
                        </style>

                        @php
                            // 16 个主菜单项在单列下过长，按对半拆成两列展示。
                            $columns = array_chunk($entries, max(1, (int) ceil(count($entries) / 2)));
                        @endphp

                        <div class="col-md-12">
                            <fieldset name="navigation-main">
                                <x-form.legend>
                                    {{ trans('admin/settings/general.navigation_section_main') }}
                                </x-form.legend>

                                <div class="row">
                                    @foreach ($columns as $columnEntries)
                                        <div class="col-md-6">
                                            <div class="nav-visibility-list">
                                                @foreach ($columnEntries as $entry)
                                                    <div class="checkbox">
                                                        <label>
                                                            <input type="checkbox" name="hidden[]" value="{{ $entry['key'] }}"
                                                                   class="nav-visibility-checkbox"
                                                                   {{ $entry['visible'] ? '' : 'checked' }}>
                                                            {{ $entry['label'] }}
                                                        </label>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </fieldset>
                        </div>

                        <div class="col-md-12">
                            <p class="help-block">
                                <x-icon type="info" /> {{ trans('admin/settings/general.navigation_visibility_note') }}
                            </p>
                        </div>

                    </div> <!--/.box-body-->
                    <div class="box-footer">
                        <div class="text-left col-md-6">
                            <a class="btn btn-link text-left" href="{{ route('settings.index') }}">{{ trans('button.cancel') }}</a>
                        </div>
                        <div class="text-right col-md-6">
                            <button type="button" class="btn btn-default" onclick="var boxes = document.querySelectorAll('.nav-visibility-checkbox'); for (var i = 0; i < boxes.length; i++) { boxes[i].checked = false; } document.getElementById('create-form').submit();">
                                <x-icon type="undo" /> {{ trans('admin/settings/general.navigation_restore_defaults') }}
                            </button>
                            <button type="submit" class="btn btn-primary"><x-icon type="checkmark" /> {{ trans('general.save') }}</button>
                        </div>
                    </div>
                </div> <!-- /box -->
            </div> <!-- /.col-md-8-->
        </div>

    </form>

@stop
