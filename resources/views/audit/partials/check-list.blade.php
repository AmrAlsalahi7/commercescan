@if(empty($items))
    <p class="meta">لا توجد عناصر.</p>
@else
<ul>
    @foreach($items as $item)
        <li class="item {{ $type === 'passed' ? 'passed' : '' }}">
            <span class="item-title">
                @if($type === 'issues')
                    <span class="badge badge-{{ $item['type'] ?? 'info' }}">
                        @if(($item['type'] ?? '') === 'error') خطأ
                        @elseif(($item['type'] ?? '') === 'warning') تحذير
                        @else ملاحظة
                        @endif
                    </span>
                @endif
                {{ $item['title'] }}
            </span>
            @if(!empty($item['message']))
                <div class="item-message">{{ $item['message'] }}</div>
            @endif
            @if(!empty($item['fix']))
                <div class="item-fix">اقتراح: {{ $item['fix'] }}</div>
            @endif
            @if(!empty($item['where_to_find']))
                <div class="item-where">📍 {{ $item['where_to_find'] }}</div>
            @endif
        </li>
    @endforeach
</ul>
@endif
