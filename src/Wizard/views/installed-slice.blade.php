@extends($layout ?? 'layouts.app')

@section('content')
<div class="space-y-4">
    <div class="card" style="margin-bottom:16px">
        <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-start;gap:12px">
            <div>
                <h1 class="page-title" style="margin:0">{{ $declaration['label'] }}</h1>
                <p class="page-sub" style="margin:6px 0 8px">{{ $declaration['description'] ?: 'Declaration-based real-view derived from active slice metadata.' }}</p>
                <div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center">
                    <span class="pill">{{ $declaration['state'] }}</span>
                    <span class="pill pill-neutral">v{{ $declaration['version'] }}</span>
                    <span class="pill pill-gold">{{ $declaration['kind'] }}</span>
                    @if(!empty($declaration['publisher']))
                        <span class="chip">{{ $declaration['publisher'] }}</span>
                    @endif
                    <code class="small muted">{{ $declaration['name'] }}</code>
                </div>
            </div>
            <div style="display:flex;gap:8px;align-items:center">
                @if($isInspector)
                    <span class="pill pill-neutral">Read-only (Inspector)</span>
                @endif
                @if($canUninstall)
                    <form method="post" action="{{ route('laraslice.installed_slices.uninstall', ['slice' => $declaration['slug']]) }}" onsubmit="return confirm('Uninstall {{ addslashes($declaration['label']) }}?')">
                        @csrf
                        <button type="submit" class="btn-sm btn-remove">Uninstall</button>
                    </form>
                @endif
            </div>
        </div>
    </div>

    <div class="card" style="margin-bottom:16px">
        <h2 style="margin-top:0">Declared Entities &amp; Fields</h2>
        <p class="muted small">Rendered directly from the slice declaration — package code is never executed.</p>

        @forelse($declaration['entities'] as $entity)
            <div style="margin-top:16px;padding-top:12px;border-top:1px solid var(--line, #e5e9f0)">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:8px">
                    <div>
                        <h3 style="margin:0">{{ $entity['label'] }}</h3>
                        @if(!empty($entity['description']))
                            <p class="muted small" style="margin:2px 0 0">{{ $entity['description'] }}</p>
                        @endif
                    </div>
                    <span class="chip">{{ count($entity['fields']) }} {{ count($entity['fields']) === 1 ? 'field' : 'fields' }}</span>
                </div>

                @if(!empty($entity['fields']))
                    <div class="tablewrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Field</th>
                                    <th>Label</th>
                                    <th>Type</th>
                                    <th>Constraints</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($entity['fields'] as $field)
                                    <tr>
                                        <td><code>{{ $field['name'] }}</code></td>
                                        <td>{{ $field['label'] }}</td>
                                        <td><span class="chip">{{ $field['type'] }}</span></td>
                                        <td class="small muted">
                                            {{ !empty($field['required']) ? 'required' : 'optional' }}
                                            @if(!empty($field['values']))
                                                · values: {{ implode(' | ', $field['values']) }}
                                            @endif
                                            @if($field['default'] !== null && $field['default'] !== '')
                                                · default: {{ is_bool($field['default']) ? ($field['default'] ? 'true' : 'false') : $field['default'] }}
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p class="muted small">No fields declared for this entity.</p>
                @endif

                @if(!empty($entity['rules']))
                    <ul class="small muted" style="margin:8px 0 0;padding-left:18px">
                        @foreach($entity['rules'] as $rule)
                            <li>{{ $rule }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @empty
            <p class="muted">No entities or fields declared.</p>
        @endforelse
    </div>

    <div class="grid2">
        <div class="card">
            <h3 style="margin-top:0">Declared Capabilities &amp; Permissions</h3>
            <p class="small"><strong>Capabilities:</strong>
                @forelse($declaration['capabilities'] as $cap)
                    <span class="chip">{{ $cap }}</span>
                @empty
                    <span class="muted">None</span>
                @endforelse
            </p>
            <p class="small"><strong>Permissions:</strong>
                @forelse($declaration['permissions'] as $perm)
                    <span class="chip">{{ $perm }}</span>
                @empty
                    <span class="muted">None</span>
                @endforelse
            </p>
            <p class="small"><strong>Routes:</strong>
                @forelse($declaration['routes'] as $r)
                    <code class="chip">{{ $r }}</code>
                @empty
                    <span class="muted">None</span>
                @endforelse
            </p>
        </div>

        <div class="card">
            <h3 style="margin-top:0">Declarative Fixtures</h3>
            @if(!empty($declaration['fixtures']))
                <div class="tablewrap">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Expectation</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($declaration['fixtures'] as $fx)
                                <tr>
                                    <td><code>{{ $fx['id'] ?? '—' }}</code></td>
                                    <td>{{ $fx['expect'] ?? ($fx['assert'] ?? json_encode($fx)) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="muted small">No fixtures declared.</p>
            @endif
        </div>
    </div>
</div>
@endsection
