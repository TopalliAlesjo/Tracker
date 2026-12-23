{{-- Categorie del progetto: aggiungi, rinomina nella riga, elimina. --}}
<x-admin.card :title="__('Categorie')" icon="fa-sitemap" :description="__('Dicono di che cosa parla un\'anomalia. Chi segnala ne sceglie una.')" flush>
	<form wire:submit="addCategory" class="people-toolbar-form">
		<div class="people-inline">
			<input id="p-category" type="text" maxlength="128" wire:model="newCategory" placeholder="{{ __('Nuova categoria, per esempio «Pagamenti»') }}" aria-label="{{ __('Nuova categoria') }}">
			<button type="submit" class="btn btn-primary">{{ __('Aggiungi') }}</button>
		</div>
		@error('newCategory') <span class="field-error" role="alert">{{ $message }}</span> @enderror
	</form>
@if ($categories->isEmpty())
	<x-admin.empty icon="fa-sitemap" :title="__('Nessuna categoria del progetto')">
		{{ $globalCategories !== [] ? __('Per ora si usano solo quelle comuni, qui sotto.') : __('Scrivi qui sopra la prima: aiuta a trovare le anomalie simili.') }}
	</x-admin.empty>
@else
	<div class="adm-table-wrap">
		<table class="adm-table people-table">
			<thead><tr><th>{{ __('Categoria') }}</th><th class="is-num">{{ __('Anomalie') }}</th><th><span class="sr-only">{{ __('Azioni') }}</span></th></tr></thead>
			<tbody>
@foreach ($categories as $category)
@php($used = $categoryTickets[$category->id] ?? 0)
				<tr wire:key="category-{{ $category->id }}">
@if ($editingCategoryId === $category->id)
					<td colspan="3">
						<form wire:submit="renameCategory" wire:keydown.escape="cancelCategory">
							<div class="people-inline">
								<input type="text" maxlength="128" wire:model="categoryName" aria-label="{{ __('Nuovo nome di :category', ['category' => $category->name]) }}" x-init="$el.focus()">
								<button type="submit" class="btn btn-primary">{{ __('Salva') }}</button>
								<button type="button" class="btn btn-white" wire:click="cancelCategory">{{ __('Annulla') }}</button>
							</div>
							@error('categoryName') <span class="field-error" role="alert">{{ $message }}</span> @enderror
						</form>
					</td>
@else
					<td><span class="adm-main">{{ $category->name }}</span></td>
					<td class="is-num" data-label="{{ __('Anomalie') }}">{{ $used }}</td>
					<td>
						<div class="adm-actions">
							<button type="button" class="btn btn-white" wire:click="editCategory({{ $category->id }})" aria-label="{{ __('Rinomina :category', ['category' => $category->name]) }}">{{ __('Rinomina') }}</button>
							<button type="button" class="btn btn-danger" wire:click="deleteCategory({{ $category->id }})" aria-label="{{ __('Elimina :category', ['category' => $category->name]) }}"
								wire:confirm="{{ __('Eliminare la categoria «:category»? :used', ['category' => $category->name, 'used' => $used === 0 ? __('Nessuna anomalia la usa.') : trans_choice(':count anomalia resta, senza categoria.|:count anomalie restano, senza categoria.', $used)]) }}">{{ __('Elimina') }}</button>
						</div>
					</td>
@endif
				</tr>
@endforeach
			</tbody>
		</table>
	</div>
@endif
@if ($globalCategories !== [])
	<div class="people-global">
		<p class="adm-hint">{{ __('Categorie comuni, valide in tutti i progetti. Si escludono da Generale, in «Avanzate».') }}</p>
		<div class="adm-chips">
@foreach ($globalCategories as $name)
			<span class="adm-chip">{{ $name }}</span>
@endforeach
		</div>
	</div>
@endif
</x-admin.card>
