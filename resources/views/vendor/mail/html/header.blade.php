@props(['url'])
<tr>
<td class="header">
<a href="{{ $url }}" class="wordmark" style="display: inline-block;">
<span class="record">&nbsp;</span>{{ strtolower(trim($slot)) }}
</a>
</td>
</tr>
