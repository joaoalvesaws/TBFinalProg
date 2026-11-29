<?php
// src/privacidade.php
// Política de privacidade (LGPD). Página pública.
//
// ATENÇÃO: Preencha os trechos entre [COLCHETES] com os dados oficiais
// da organização antes de disponibilizar o sistema ao público.

require __DIR__ . '/includes/sessao.php';
require __DIR__ . '/includes/util.php';

$usuarioLogado = function_exists('usuarioAtual') ? usuarioAtual() : null;
$linkVoltar    = $usuarioLogado ? '/minhas_escalas.php' : '/index.php';

$tituloPagina = 'Política de privacidade';
include __DIR__ . '/includes/topo.php';
?>

<style>
    .card-privacidade {
        background: rgba(255, 255, 255, 0.98);
        box-shadow: 0 14px 34px rgba(0, 0, 0, 0.38);
    }

    .secao-lgpd + .secao-lgpd {
        border-top: 1px solid #e2e8f0;
        padding-top: 1.35rem;
        margin-top: 1.35rem;
    }

    .numero-secao {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 26px;
        height: 26px;
        border-radius: 0.5rem;
        background-color: #eff6ff;
        color: #0d6efd;
        font-size: 0.82rem;
        font-weight: 700;
        flex-shrink: 0;
    }
</style>

<div class="row justify-content-center pb-4">
    <div class="col-12 col-lg-9 col-xl-8">

        <!-- Cabeçalho sobre o fundo estrelado -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <div>
                <h1 class="h3 fw-bold text-white mb-1 texto-sombra-fundo">
                    Política de privacidade e proteção de dados
                </h1>
                <p class="text-light small mb-0 texto-sombra-fundo">
                    Conformidade com a Lei Geral de Proteção de Dados (LGPD) · Última atualização: 15/10/2026
                </p>
            </div>

            <a href="<?= e($linkVoltar) ?>" class="btn btn-light btn-sm rounded-3 fw-medium shadow-sm d-inline-flex align-items-center gap-1">
                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                    <path fill-rule="evenodd" d="M15 8a.5.5 0 0 0-.5-.5H2.707l3.147-3.146a.5.5 0 1 0-.708-.708l-4 4a.5.5 0 0 0 0 .708l4 4a.5.5 0 0 0 .708-.708L2.707 8.5H14.5A.5.5 0 0 0 15 8"/>
                </svg>
                Voltar
            </a>
        </div>

        <!-- Cartão principal branco Kosmos -->
        <div class="card border-0 rounded-4 card-privacidade">
            <div class="card-body p-4 p-md-5 text-dark">

                <div class="secao-lgpd">
                    <h2 class="h5 fw-bold d-flex align-items-center gap-2 mb-2">
                        <span class="numero-secao">1</span>
                        <span>Quem é o responsável</span>
                    </h2>
                    <p class="text-secondary mb-0">
                        Os dados deste sistema são tratados por <strong>[Nome da Organização / Igreja]</strong>,
                        inscrita no CNPJ <strong>[00.000.000/0001-00]</strong>, que utiliza a plataforma
                        <strong>Kosmos</strong> para organizar o serviço voluntário.
                        Contato para assuntos relacionados a dados pessoais:
                        <strong>[e-mail do responsável]</strong>.
                    </p>
                </div>

                <div class="secao-lgpd">
                    <h2 class="h5 fw-bold d-flex align-items-center gap-2 mb-2">
                        <span class="numero-secao">2</span>
                        <span>Quais dados coletamos</span>
                    </h2>
                    <ul class="text-secondary mb-2 ps-3">
                        <li class="mb-1">Nome, e-mail e, caso você informe, telefone/WhatsApp.</li>
                        <li class="mb-1">A igreja e os departamentos em que você serve, além das escalas em que está incluído.</li>
                        <li class="mb-1">Os períodos em que você informa indisponibilidade (bloqueios). Não solicitamos nem armazenamos o motivo.</li>
                        <li>Registros de uso do sistema (quem realizou cada alteração e quando), para fins de segurança e auditoria.</li>
                    </ul>
                    <div class="p-3 rounded-3 bg-light border small text-secondary mb-0">
                        Saber que uma pessoa serve em uma igreja pode indicar sua convicção religiosa, classificada pela lei como dado pessoal sensível. Por isso, o acesso a essas informações é restrito a administradores e líderes, exclusivamente dentro da sua própria igreja ou departamento.
                    </div>
                </div>

                <div class="secao-lgpd">
                    <h2 class="h5 fw-bold d-flex align-items-center gap-2 mb-2">
                        <span class="numero-secao">3</span>
                        <span>Para que usamos seus dados</span>
                    </h2>
                    <ul class="text-secondary mb-0 ps-3">
                        <li class="mb-1">Montar escalas e permitir que você consulte seus dias, bloqueie datas e solicite trocas.</li>
                        <li class="mb-1">Enviar avisos sobre escalas e trocas por e-mail, notificações do aplicativo e, mediante autorização, por WhatsApp.</li>
                        <li>Manter a segurança da plataforma e o histórico de auditoria das alterações.</li>
                    </ul>
                </div>

                <div class="secao-lgpd">
                    <h2 class="h5 fw-bold d-flex align-items-center gap-2 mb-2">
                        <span class="numero-secao">4</span>
                        <span>Comunicações e WhatsApp</span>
                    </h2>
                    <p class="text-secondary mb-0">
                        Só enviamos mensagens por WhatsApp se você autorizar expressamente ao definir a sua senha.
                        Você pode revogar essa autorização a qualquer momento solicitando a um administrador ou líder.
                        Os avisos operacionais por e-mail continuam ativos enquanto seu cadastro estiver habilitado.
                    </p>
                </div>

                <div class="secao-lgpd">
                    <h2 class="h5 fw-bold d-flex align-items-center gap-2 mb-2">
                        <span class="numero-secao">5</span>
                        <span>Com quem compartilhamos</span>
                    </h2>
                    <p class="text-secondary mb-0">
                        Não vendemos nem divulgamos seus dados pessoais. Para o funcionamento técnico do <strong>Kosmos</strong>,
                        utilizamos prestadores de serviço de infraestrutura e mensageria: hospedagem na plataforma
                        <strong>Render</strong>, serviço de envio de e-mails <strong>[provedor de e-mail]</strong> e,
                        caso autorizado, serviço de envio de WhatsApp <strong>[provedor de WhatsApp]</strong>.
                        Esses serviços recebem apenas o estritamente necessário para entregar as notificações.
                    </p>
                </div>

                <div class="secao-lgpd">
                    <h2 class="h5 fw-bold d-flex align-items-center gap-2 mb-2">
                        <span class="numero-secao">6</span>
                        <span>Por quanto tempo guardamos</span>
                    </h2>
                    <p class="text-secondary mb-0">
                        Seus dados permanecem armazenados enquanto você atuar como voluntário. Ao encerrar sua participação,
                        a conta é desativada e os dados pessoais são excluídos em até 1 ano. Registros técnicos de auditoria
                        podem ser mantidos por prazo superior para segurança e cumprimento legal.
                    </p>
                </div>

                <div class="secao-lgpd">
                    <h2 class="h5 fw-bold d-flex align-items-center gap-2 mb-2">
                        <span class="numero-secao">7</span>
                        <span>Seus direitos (LGPD)</span>
                    </h2>
                    <p class="text-secondary mb-0">
                        Você pode solicitar a qualquer momento: confirmação da existência de tratamento, acesso aos seus dados,
                        correção de informações incompletas ou desatualizadas, exclusão, portabilidade, informações sobre
                        compartilhamento e revogação de consentimentos, entrando em contato com <strong>[e-mail do responsável]</strong>.
                    </p>
                </div>

                <div class="secao-lgpd">
                    <h2 class="h5 fw-bold d-flex align-items-center gap-2 mb-2">
                        <span class="numero-secao">8</span>
                        <span>Segurança das informações</span>
                    </h2>
                    <p class="text-secondary mb-0">
                        As senhas são armazenadas com criptografia forte (nunca em texto aberto), todo o tráfego ocorre
                        por conexão segura (HTTPS) e o acesso às funcionalidades é controlado de acordo com o perfil de cada usuário.
                    </p>
                </div>

            </div>
        </div>

    </div>
</div>

<?php include __DIR__ . '/includes/rodape.php'; ?>