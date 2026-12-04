<x-filament-panels::page>
    <div style="display: flex; flex-direction: column; gap: 1.5rem; max-width: 640px">
        <form wire:submit="saveLogo">
            <x-filament::section heading="Logo" description="Aparece no topo dos painéis (admin e lojista) e no site. Sem logo, mostramos o nome {{ $platformName }} (APP_NAME do .env).">
                <div style="display: flex; flex-direction: column; gap: 1rem">
                    <div style="display: flex; align-items: center; justify-content: center; min-height: 96px; padding: 1rem; border-radius: .75rem; border: 1px dashed color-mix(in oklab, currentColor 20%, transparent)">
                        @if ($logo && $logo->isPreviewable())
                            <img src="{{ $logo->temporaryUrl() }}" alt="Prévia da nova logo" style="max-height: 64px; max-width: 100%; object-fit: contain">
                        @elseif ($logoUrl)
                            <img src="{{ $logoUrl }}" alt="Logo atual da {{ $platformName }}" style="max-height: 64px; max-width: 100%; object-fit: contain">
                        @else
                            <span style="font-size: 1.25rem; font-weight: 600">{{ $platformName }}</span>
                        @endif
                    </div>

                    <label style="display: flex; flex-direction: column; gap: .375rem; font-size: .875rem; font-weight: 500">
                        {{ $logoUrl ? 'Trocar a logo' : 'Enviar logo' }}
                        <input type="file" wire:model="logo" accept="image/png,image/jpeg,image/webp" style="font-size: .875rem">
                        <span style="font-weight: 400; opacity: .75">PNG com fundo transparente funciona melhor. Formato horizontal, com até 1 MB (ex.: 400 × 100 px).</span>
                        <span wire:loading wire:target="logo" style="font-weight: 400; opacity: .75">Carregando a imagem…</span>
                        @error('logo')<span style="color: rgb(220 38 38); font-size: .8rem; font-weight: 400">{{ $message }}</span>@enderror
                    </label>

                    <div style="display: flex; gap: .5rem; flex-wrap: wrap">
                        <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="logo,saveLogo">Salvar logo</x-filament::button>
                        @if ($logoUrl)
                            <x-filament::button color="danger" outlined wire:click="removeLogo"
                                wire:confirm="Remover a logo? Os painéis e o site voltam a mostrar o nome {{ $platformName }}.">Remover logo</x-filament::button>
                        @endif
                    </div>
                </div>
            </x-filament::section>
        </form>

        <form wire:submit="saveAnalytics">
            <x-filament::section heading="Pixel e Analytics da plataforma" description="Para medir os seus anúncios que trazem lojistas. Carregam na página inicial, nos termos, nas telas de entrar e de cadastro, em &quot;Criar minha loja&quot; e na Assinatura. As vitrines usam só o Pixel de cada loja.">
                <div style="display: flex; flex-direction: column; gap: 1rem">
                    <label style="display: flex; flex-direction: column; gap: .25rem; font-size: .875rem; font-weight: 500">Pixel da Meta
                        <x-filament::input.wrapper :valid="! $errors->has('platform_meta_pixel_id')">
                            <x-filament::input type="text" inputmode="numeric" wire:model="platform_meta_pixel_id" placeholder="Ex.: 123456789012345" />
                        </x-filament::input.wrapper>
                        @error('platform_meta_pixel_id')<span style="color: rgb(220 38 38); font-size: .8rem">{{ $message }}</span>@enderror
                    </label>
                    <label style="display: flex; flex-direction: column; gap: .25rem; font-size: .875rem; font-weight: 500">Google Analytics 4
                        <x-filament::input.wrapper :valid="! $errors->has('platform_ga_id')">
                            <x-filament::input type="text" wire:model="platform_ga_id" placeholder="Ex.: G-AB12CD34EF" />
                        </x-filament::input.wrapper>
                        @error('platform_ga_id')<span style="color: rgb(220 38 38); font-size: .8rem">{{ $message }}</span>@enderror
                    </label>
                    <span style="font-size: .8rem; opacity: .75">
                        Eventos: visita (PageView), <strong>cadastro concluído</strong> quando o lojista cria a primeira loja (CompleteRegistration / sign_up)
                        e <strong>assinatura</strong> com o valor do plano (Subscribe / purchase). Suas visitas logado como admin não são enviadas.
                    </span>
                    <div>
                        <x-filament::button type="submit">Salvar</x-filament::button>
                    </div>
                </div>
            </x-filament::section>
        </form>

        <form wire:submit="saveDemo">
            <x-filament::section heading="Vitrine de exemplo" description="Uma loja real para quem visita o site ver como a vitrine funciona. Aparece como &quot;Ver uma loja de exemplo&quot; na página inicial. Escolha uma loja com fotos bonitas e vários produtos.">
                <div style="display: flex; flex-direction: column; gap: 1rem">
                    <label style="display: flex; flex-direction: column; gap: .25rem; font-size: .875rem; font-weight: 500">Loja
                        <x-filament::input.wrapper :valid="! $errors->has('demo_store')">
                            <x-filament::input.select wire:model="demo_store">
                                <option value="">Nenhuma (não mostrar o link)</option>
                                @foreach ($storeOptions as $slug => $name)
                                    <option value="{{ $slug }}">{{ $name }} ({{ $slug }})</option>
                                @endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                        @error('demo_store')<span style="color: rgb(220 38 38); font-size: .8rem">{{ $message }}</span>@enderror
                        @if ($demoUrl)
                            <span style="font-weight: 400; font-size: .8rem; opacity: .75">No ar: <a href="{{ $demoUrl }}" target="_blank" rel="noopener" style="text-decoration: underline">{{ $demoUrl }}</a></span>
                        @endif
                    </label>
                    <div>
                        <x-filament::button type="submit">Salvar</x-filament::button>
                    </div>
                </div>
            </x-filament::section>
        </form>

        <form wire:submit="save">
            <x-filament::section heading="Dados da empresa" description="Opcionais. Quando preenchidos, aparecem no rodapé do site e nos Termos de uso e na Política de privacidade.">
                <div style="display: flex; flex-direction: column; gap: 1rem">
                    <label style="display: flex; flex-direction: column; gap: .25rem; font-size: .875rem; font-weight: 500">Razão social
                        <x-filament::input.wrapper :valid="! $errors->has('company_name')">
                            <x-filament::input type="text" wire:model="company_name" placeholder="Ex.: {{ $platformName }} Tecnologia Ltda." />
                        </x-filament::input.wrapper>
                        @error('company_name')<span style="color: rgb(220 38 38); font-size: .8rem">{{ $message }}</span>@enderror
                    </label>

                    <label style="display: flex; flex-direction: column; gap: .25rem; font-size: .875rem; font-weight: 500">CNPJ
                        <x-filament::input.wrapper :valid="! $errors->has('company_document')">
                            <x-filament::input type="text" inputmode="numeric" wire:model="company_document" placeholder="00.000.000/0000-00" />
                        </x-filament::input.wrapper>
                        @error('company_document')<span style="color: rgb(220 38 38); font-size: .8rem">{{ $message }}</span>@enderror
                    </label>

                    <div>
                        <x-filament::button type="submit">Salvar</x-filament::button>
                    </div>
                </div>
            </x-filament::section>
        </form>

        <form wire:submit="saveLegal">
            <x-filament::section heading="Termos e privacidade" description="Aparecem nos Termos de uso e na Política de privacidade. Os campos vazios são trocados por um texto neutro, sem colchetes.">
                @php
                    $field = 'display: flex; flex-direction: column; gap: .25rem; font-size: .875rem; font-weight: 500';
                    $hint = 'font-weight: 400; font-size: .8rem; opacity: .75';
                    $error = 'color: rgb(220 38 38); font-size: .8rem';
                @endphp
                <div style="display: flex; flex-direction: column; gap: 1rem">
                    @unless ($legalComplete)
                        <div style="padding: .75rem 1rem; border-radius: .75rem; background: #F6EAD7; color: #5C3A10; font-size: .875rem">
                            Enquanto o e-mail de suporte, o encarregado e a data de atualização não forem preenchidos, os Termos e a Privacidade mostram o aviso "Modelo inicial".
                        </div>
                    @endunless

                    <label style="{{ $field }}">E-mail de suporte
                        <x-filament::input.wrapper :valid="! $errors->has('support_email')">
                            <x-filament::input type="email" wire:model="support_email" placeholder="suporte@exibomais.com.br" />
                        </x-filament::input.wrapper>
                        <span style="{{ $hint }}">Contato dos Termos e canal para pedidos sobre dados pessoais.</span>
                        @error('support_email')<span style="{{ $error }}">{{ $message }}</span>@enderror
                    </label>

                    <label style="{{ $field }}">Provedor de hospedagem
                        <x-filament::input.wrapper :valid="! $errors->has('hosting_provider')">
                            <x-filament::input type="text" wire:model="hosting_provider" placeholder="Ex.: Hostinger, Locaweb, KingHost" />
                        </x-filament::input.wrapper>
                        <span style="{{ $hint }}">Empresa onde ficam os servidores do site.</span>
                        @error('hosting_provider')<span style="{{ $error }}">{{ $message }}</span>@enderror
                    </label>

                    <div style="display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr))">
                        <label style="{{ $field }}">Encarregado de dados (DPO)
                            <x-filament::input.wrapper :valid="! $errors->has('dpo_name')">
                                <x-filament::input type="text" wire:model="dpo_name" placeholder="Nome da pessoa responsável" />
                            </x-filament::input.wrapper>
                            @error('dpo_name')<span style="{{ $error }}">{{ $message }}</span>@enderror
                        </label>
                        <label style="{{ $field }}">E-mail do encarregado
                            <x-filament::input.wrapper :valid="! $errors->has('dpo_email')">
                                <x-filament::input type="email" wire:model="dpo_email" placeholder="Vazio = usa o de suporte" />
                            </x-filament::input.wrapper>
                            @error('dpo_email')<span style="{{ $error }}">{{ $message }}</span>@enderror
                        </label>
                    </div>

                    <label style="{{ $field }}; max-width: 220px">Data da última atualização
                        <x-filament::input.wrapper :valid="! $errors->has('legal_updated_at')">
                            <x-filament::input type="date" wire:model="legal_updated_at" />
                        </x-filament::input.wrapper>
                        @error('legal_updated_at')<span style="{{ $error }}">{{ $message }}</span>@enderror
                    </label>

                    <div>
                        <x-filament::button type="submit">Salvar</x-filament::button>
                    </div>
                </div>
            </x-filament::section>
        </form>
    </div>
</x-filament-panels::page>
