<?php

namespace Database\Seeders;

use App\Models\Faq;
use App\Models\Store;
use Illuminate\Database\Seeder;

/**
 * Perguntas frequentes iniciais da página inicial.
 *
 * Pode rodar em produção quantas vezes quiser: só cria as perguntas que ainda não existem
 * (compara pelo texto da pergunta) e nunca sobrescreve o que foi editado no admin.
 *
 *   php artisan db:seed --class=FaqSeeder --force
 *   (na Hostinger: php -d disable_functions= artisan db:seed --class=FaqSeeder --force)
 */
class FaqSeeder extends Seeder
{
    public function run(): void
    {
        $app = config('app.name');
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'exibomais.com.br';
        $graceDays = Store::GRACE_DAYS;

        $faqs = [
            [
                'Como funciona o '.$app.'?',
                "Você cadastra seus produtos com fotos, preços, cores e tamanhos e ganha uma vitrine online com link próprio. A cliente abre o link, escolhe as peças, monta a sacola e envia o pedido pelo WhatsApp da loja, já com tudo anotado: código do pedido, peças, cores, tamanhos e total. Você só combina o pagamento e a entrega.",
            ],
            [
                'A cliente paga pelo site?',
                "Não. O {$app} é um catálogo com pedidos pelo WhatsApp, sem checkout. O pagamento (Pix, cartão, dinheiro) e a entrega ou retirada são combinados direto entre você e a cliente, do jeito que você já faz hoje. Você pode descrever as formas de pagamento e de entrega na página \"Sobre\" da sua vitrine.",
            ],
            [
                'A cliente precisa criar conta ou baixar aplicativo?',
                'Não. Ela só abre o link da sua loja no celular ou no computador, escolhe as peças e toca em enviar pelo WhatsApp. Sem cadastro, sem senha e sem aplicativo.',
            ],
            [
                'Tem taxa por venda?',
                'Não. Você paga só a mensalidade, não importa quanto venda. Não cobramos comissão nem taxa por pedido.',
            ],
            [
                'Preciso de CNPJ?',
                'Não. Você pode criar a loja e assinar com CPF ou CNPJ.',
            ],
            [
                'Qual vai ser o endereço da minha loja?',
                "Sua vitrine fica em {$host}/nome-da-sua-loja. Você escolhe o nome ao criar a loja e coloca esse link na bio do Instagram, no status e nos grupos do WhatsApp. Dá para mudar depois nas configurações, mas o link antigo deixa de funcionar.",
            ],
            [
                'Como fico sabendo que chegou um pedido?',
                "A mensagem chega no WhatsApp da loja com o pedido completo. Além disso, o pedido fica salvo no painel, onde você marca como Em atendimento, Vendido ou Cancelado. Você também pode receber aviso por e-mail, som no painel e notificação no celular ou no computador, mesmo com o navegador fechado.",
            ],
            [
                'Consigo mostrar cores e tamanhos e marcar o que esgotou?',
                'Sim. Cada produto pode ter várias cores, com fotos de cada cor, e os tamanhos disponíveis. Quando um tamanho esgota, ele aparece riscado; a cliente pode tocar nele e pedir pelo WhatsApp para ser avisada quando voltar.',
            ],
            [
                'Vou saber quantas pessoas visitam minha vitrine?',
                'Sim. Na área de Métricas você vê visitantes, de onde eles vêm (Instagram, WhatsApp, Facebook), os produtos mais vistos, mais pedidos e mais vendidos, o que as clientes procuram e não encontram, e as clientes que compraram e sumiram, com um botão para chamar no WhatsApp. Toda segunda você também recebe um resumo da semana por e-mail.',
            ],
            [
                'Posso ter outras pessoas cuidando da loja?',
                'Sim. Você pode convidar até 4 pessoas para a equipe, cada uma com o seu login. A equipe atende os pedidos, cadastra produtos e vê as métricas, mas só você acessa a assinatura e as configurações da loja.',
            ],
            [
                'Preciso entender de tecnologia?',
                'Não. O cadastro é feito em poucos minutos, pelo celular ou pelo computador: nome da loja, WhatsApp que recebe os pedidos e as primeiras peças. Não precisa de site, domínio nem programador.',
            ],
            [
                'Como funciona o teste grátis?',
                'Você usa tudo sem pagar durante o período de teste, sem cadastrar cartão. Se assinar ainda no teste, a primeira cobrança só vence no fim dele, então você não perde nenhum dia grátis. Avisamos por e-mail antes de o teste acabar.',
            ],
            [
                'Quais são as formas de pagamento da assinatura?',
                'Pix, boleto ou cartão de crédito. No cartão, a cobrança é automática todo mês. Você pode trocar a forma de pagamento pelo painel quando quiser.',
            ],
            [
                'E se o pagamento atrasar?',
                "Avisamos por e-mail e no painel. A vitrine continua no ar por mais {$graceDays} dias para dar tempo de pagar. Se não for pago, ela sai do ar, mas volta assim que o pagamento é confirmado, com tudo como estava.",
            ],
            [
                'Posso cancelar quando quiser?',
                'Sim, pelo próprio painel, sem multa e sem fidelidade. A vitrine fica no ar até o fim do período já pago.',
            ],
            [
                'O que acontece com meus produtos se a vitrine sair do ar?',
                'Ficam guardados. Produtos, fotos, pedidos e configurações são mantidos por 6 meses depois que a vitrine sai do ar (fim do teste, falta de pagamento ou cancelamento). Se assinar nesse prazo, sua loja volta exatamente como estava.',
            ],
            [
                'Posso ter mais de uma loja?',
                'Sim. Com a mesma conta você pode criar outras lojas pelo menu do painel. Cada loja tem a sua vitrine, os seus pedidos e a sua assinatura.',
            ],
            [
                'Funciona para outros segmentos além de roupas?',
                'Sim. Calçados, acessórios, bijuterias, cosméticos, moda infantil, decoração: qualquer loja que vende pelo WhatsApp e quer mostrar os produtos de um jeito organizado.',
            ],
        ];

        $next = (int) Faq::query()->max('sort');

        foreach ($faqs as [$question, $answer]) {
            $faq = Faq::query()->firstOrNew(['question' => $question]);

            if (! $faq->exists) {
                $faq->fill(['answer' => $answer, 'is_published' => true, 'sort' => ++$next])->save();
            }
        }
    }
}
