<x-site.layout title="Política de privacidade">
    <article class="container legal">
        <h1 class="page-title" style="font-size: clamp(34px, 4vw, 48px)">Política de <span class="serif">privacidade</span></h1>
        @if ($updatedAt = \App\Support\Platform::legalUpdatedAt())
            <p class="muted">Última atualização: {{ $updatedAt->format('d/m/Y') }}</p>
        @endif
        @unless (\App\Support\Platform::legalComplete())
            <div class="notice notice-amber">Modelo inicial. Revise com um advogado e preencha os dados em Configurações (admin) antes de publicar.</div>
        @endunless

        <p>Esta política explica como o {{ config('app.name') }} @if ($id = \App\Support\Platform::identification()) ({{ $id }}) @endif trata dados pessoais, de acordo com a Lei Geral de Proteção de Dados (Lei nº 13.709/2018 — LGPD).</p>

        <h2>1. Dados dos lojistas</h2>
        <p><strong>Quais:</strong> nome, e-mail, senha (armazenada de forma criptografada), dados da loja, WhatsApp e, para a assinatura, nome ou razão social, CPF/CNPJ, e-mail e telefone de cobrança.</p>
        <p><strong>Para quê:</strong> criar e manter a conta, prestar o serviço, cobrar a assinatura, enviar avisos (como pedidos novos) e cumprir obrigações legais. Nesses casos o {{ config('app.name') }} é o <strong>controlador</strong> dos dados.</p>

        <h2>2. Dados dos clientes das lojas</h2>
        <p>Quando um cliente envia um pedido pela vitrine, coletamos <strong>nome, WhatsApp e os itens do pedido</strong>, que ficam disponíveis no painel da loja para o atendimento. A loja é a <strong>controladora</strong> desses dados e o {{ config('app.name') }} atua como <strong>operador</strong>, tratando-os apenas para viabilizar o pedido. Dúvidas sobre esses dados devem ser enviadas à loja; também podemos encaminhar pedidos de titulares {!! \App\Support\Platform::contactPhrase() !!}.</p>
        <p>A sacola e os favoritos ficam salvos no navegador do cliente e na sessão, sem criação de conta.</p>
        <p>Também registramos <strong>estatísticas anônimas de uso da vitrine</strong> (visitas, produtos vistos, buscas, peças colocadas na sacola e a origem da visita, como Instagram ou Google) para mostrar métricas à loja. Esses registros não guardam IP, nome nem telefone: o visitante é identificado por um código que muda todo dia. As estatísticas são apagadas após 13 meses.</p>

        <h2>3. Compartilhamento</h2>
        <p>Compartilhamos dados apenas com: a loja (no caso dos pedidos); o Asaas, para processar a cobrança da assinatura dos lojistas; e provedores de hospedagem e e-mail necessários à operação. Não vendemos dados pessoais.</p>

        <h2>4. Armazenamento e segurança</h2>
        <p>Os dados ficam em servidores {{ ($hosting = \App\Support\Platform::hostingProvider()) ? 'de '.$hosting : 'de hospedagem contratados' }} e são protegidos por medidas técnicas como conexão segura (HTTPS), senhas criptografadas e controle de acesso por loja.</p>

        <h2>5. Por quanto tempo</h2>
        <p>Mantemos os dados enquanto a conta estiver ativa e pelo prazo necessário para cumprir obrigações legais. Se a vitrine sair do ar (fim do teste sem assinatura, falta de pagamento ou cancelamento), os dados da loja e os pedidos recebidos são mantidos por <strong>6 (seis) meses</strong>, para permitir a reativação, e depois podem ser excluídos definitivamente, exceto os registros que a lei nos obriga a guardar. Lojistas podem pedir a exclusão da conta e dos dados a qualquer momento {!! \App\Support\Platform::contactPhrase() !!}.</p>

        <h2>6. Seus direitos</h2>
        <p>Você pode pedir confirmação de tratamento, acesso, correção, anonimização, portabilidade e exclusão dos seus dados, além de informações sobre compartilhamento, {!! \App\Support\Platform::contactPhrase() !!}.</p>

        <h2>7. Cookies</h2>
        <p>Usamos cookies essenciais para manter a sessão (login e sacola) e o funcionamento do site. @if (\App\Support\PlatformAnalytics::enabled()) No site e nas telas de cadastro e assinatura da plataforma usamos o Pixel da Meta e o Google Analytics para medir visitas e o resultado dos nossos anúncios; esses serviços podem gravar cookies no seu navegador. @else A plataforma não usa cookies de publicidade. @endif Cada lojista pode ativar, na própria vitrine, o Pixel da Meta e o Google Analytics para medir visitas e anúncios; nesse caso, esses serviços podem gravar cookies no navegador de quem visita aquela vitrine, e o lojista é o responsável por esse uso. Você pode bloquear ou apagar cookies nas configurações do seu navegador.</p>

        <h2>8. Contato do encarregado (DPO)</h2>
        <p>{{ \App\Support\Platform::dpoName() }}, que pode ser contatado {!! \App\Support\Platform::dpoContactPhrase() !!}.</p>
    </article>
</x-site.layout>
