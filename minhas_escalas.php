<?php
// Tela do voluntário + Visão Geral com Responsáveis e Funções para Administradores.
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require __DIR__ . '/includes/sessao.php';
require_once __DIR__ . '/includes/auditoria.php';

$usuario = exigirLogin();

// Verifica perfil administrativo
$ehAdmin = in_array($usuario['perfil'] ?? '', ['ADMIN_GERAL', 'ADMIN_IGREJA'], true);

$diasSemana = [
    'domingo', 'segunda-feira', 'terça-feira', 'quarta-feira',
    'quinta-feira', 'sexta-feira', 'sábado'
];

$mesesCurtos = [
    1 => 'JAN', 2 => 'FEV', 3 => 'MAR', 4 => 'ABR',
    5 => 'MAI', 6 => 'JUN', 7 => 'JUL', 8 => 'AGO',
    9 => 'SET', 10 => 'OUT', 11 => 'NOV', 12 => 'DEZ'
];

function dataBR(string $data): string
{
    return date('d/m/Y', strtotime($data));
}

function gerarLinkGoogleAgenda(
    string $titulo,
    string $inicio,
    string $fim,
    string $local = '',
    string $descricao = ''
): string {
    return 'https://calendar.google.com/calendar/render?action=TEMPLATE'
        . '&text=' . urlencode($titulo)
        . '&dates='
        . date('Ymd\THis', strtotime($inicio))
        . '/'
        . date('Ymd\THis', strtotime($fim))
        . '&location=' . urlencode($local)
        . '&details=' . urlencode($descricao);
}

// ---------------------------------------------------------------
// Ação (POST): confirmar presença
// ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerificar();

    $escalaId = (int) ($_POST['escala_id'] ?? 0);
    $mensagem = ['tipo' => 'erro', 'texto' => 'Ação inválida.'];

    if (($_POST['acao'] ?? '') === 'confirmar') {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "UPDATE escalas es
                   JOIN eventos ev ON ev.id = es.evento_id
                    SET es.status = 'ACEITA'
                  WHERE es.id = ?
                    AND es.usuario_id = ?
                    AND es.status = 'ENVIADA'
                    AND TIMESTAMP(ev.data, ev.hora_fim) >= NOW()"
            );
            $stmt->execute([$escalaId, $usuario['id']]);

            if ($stmt->rowCount() === 1) {
                if (function_exists('registrarAuditoria')) {
                    registrarAuditoria($pdo, (int) $usuario['id'], 'ESCALA_CONFIRMADA', 'escalas', $escalaId);
                }
                $mensagem = ['tipo' => 'sucesso', 'texto' => 'Presença confirmada. Obrigado!'];
            } else {
                $mensagem = ['tipo' => 'erro', 'texto' => 'Não foi possível confirmar esta escala.'];
            }

            $pdo->commit();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    $_SESSION['flash'] = $mensagem;
    header('Location: minhas_escalas.php');
    exit;
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// ---------------------------------------------------------------
// Dados da tela - Minhas Escalas (Voluntário)
// ---------------------------------------------------------------
$sqlBase = "SELECT es.id, es.funcao, es.status,
                   ev.nome AS evento, ev.data, ev.hora_inicio, ev.hora_fim,
                   d.nome AS departamento,
                   i.nome AS igreja,
                   (SELECT COUNT(*) FROM trocas t
                     WHERE t.escala_id = es.id
                       AND t.status IN ('PENDENTE', 'AGUARDANDO_LIDER')) AS trocas_abertas
              FROM escalas es
              JOIN eventos ev      ON ev.id = es.evento_id
              JOIN departamentos d ON d.id  = es.departamento_id
              JOIN igrejas i       ON i.id  = ev.igreja_id
             WHERE es.usuario_id = ?
               AND es.status IN ('ENVIADA', 'ACEITA')";

// Próximas
$stmt = $pdo->prepare(
    $sqlBase . ' AND TIMESTAMP(ev.data, ev.hora_fim) >= NOW()
                 ORDER BY ev.data, ev.hora_inicio'
);
$stmt->execute([$usuario['id']]);
$proximas = $stmt->fetchAll();

// Conta quantas escalas futuras ainda aguardam confirmação do voluntário
$totalPendentes = 0;
foreach ($proximas as $es) {
    if ($es['status'] === 'ENVIADA') {
        $totalPendentes++;
    }
}

// Anteriores (as 10 mais recentes)
$stmt = $pdo->prepare(
    $sqlBase . ' AND TIMESTAMP(ev.data, ev.hora_fim) < NOW()
                 ORDER BY ev.data DESC, ev.hora_inicio DESC
                 LIMIT 10'
);
$stmt->execute([$usuario['id']]);
$anteriores = $stmt->fetchAll();

// ---------------------------------------------------------------
// Dados da tela - Visão Geral (Apenas para ADMIN_GERAL e ADMIN_IGREJA)
// ---------------------------------------------------------------
$eventosAdmin = [];
$responsaveis = [];

if ($ehAdmin) {
    if (($usuario['perfil'] ?? '') === 'ADMIN_GERAL') {
        $stmtEv = $pdo->query(
            "SELECT e.id, e.nome, e.data, e.hora_inicio, e.hora_fim, i.nome AS igreja
               FROM eventos e
               JOIN igrejas i ON i.id = e.igreja_id
              WHERE TIMESTAMP(e.data, e.hora_fim) >= NOW()
              ORDER BY e.data, e.hora_inicio"
        );
    } else {
        $stmtEv = $pdo->prepare(
            "SELECT e.id, e.nome, e.data, e.hora_inicio, e.hora_fim, i.nome AS igreja
               FROM eventos e
               JOIN igrejas i ON i.id = e.igreja_id
              WHERE TIMESTAMP(e.data, e.hora_fim) >= NOW()
                AND e.igreja_id = ?
              ORDER BY e.data, e.hora_inicio"
        );
        $stmtEv->execute([$usuario['igreja_id'] ?? 0]);
    }
    $eventosAdmin = $stmtEv->fetchAll();

    if ($eventosAdmin) {
        $ids = array_column($eventosAdmin, 'id');
        $in  = implode(',', array_fill(0, count($ids), '?'));

        $stmtResp = $pdo->prepare(
            "SELECT es.evento_id, u.nome AS pessoa, es.funcao, d.nome AS departamento
               FROM escalas es
               JOIN usuarios u ON u.id = es.usuario_id
               JOIN departamentos d ON d.id = es.departamento_id
              WHERE es.evento_id IN ($in)
              ORDER BY u.nome"
        );
        $stmtResp->execute($ids);

        foreach ($stmtResp->fetchAll() as $r) {
            $papel = !empty($r['funcao']) ? $r['funcao'] : $r['departamento'];
            $responsaveis[(int) $r['evento_id']][] = [
                'pessoa' => $r['pessoa'],
                'papel'  => $papel
            ];
        }
    }
}

$rotuloStatus = [
    'ENVIADA' => ['texto' => 'Aguardando confirmação', 'classe' => 'warning text-dark', 'borda' => 'border-warning'],
    'ACEITA'  => ['texto' => 'Confirmada',             'classe' => 'success',           'borda' => 'border-success'],
];

$titulo = 'Minhas escalas';
include __DIR__ . '/includes/topo.php';
?>

<style>
    /* Fundo estrelado fixo e rolagem fluida no desktop e Android */
    html, body {
        margin: 0;
        padding: 0;
        width: 100%;
        min-height: 100%;
        background-color: #090d16 !important;
        overflow-x: clip;
        touch-action: pan-y;
        -webkit-overflow-scrolling: touch;
    }

    .fundo-estrelado {
        position: fixed;
        top: -60px;
        left: 0;
        right: 0;
        bottom: -60px;
        z-index: 0;
        background-color: #090d16;
        background-image: linear-gradient(160deg, rgba(9, 13, 22, 0.58) 0%, rgba(13, 27, 48, 0.68) 100%), url('/img/fundoestrelado.jpg');
        background-position: center center;
        background-size: cover;
        background-repeat: no-repeat;
        pointer-events: none;
    }

    /* Destaque escuro translúcido para a barra de navegação superior */
    header, nav.navbar {
        position: relative;
        z-index: 1030;
        background: rgba(9, 13, 22, 0.85) !important;
        backdrop-filter: blur(8px);
        -webkit-backdrop-filter: blur(8px);
        border-bottom: 1px solid rgba(255, 255, 255, 0.14);
        box-shadow: 0 4px 18px rgba(0, 0, 0, 0.35);
    }

    nav.navbar .navbar-brand,
    nav.navbar .nav-link,
    nav.navbar .navbar-text,
    nav.navbar > .container a,
    nav.navbar > .container-fluid a {
        color: rgba(255, 255, 255, 0.92) !important;
    }

    nav.navbar .nav-link:hover,
    nav.navbar .nav-link.active {
        color: #ffffff !important;
    }

    /* Mantém itens de menu dropdown legíveis sobre fundo claro */
    nav.navbar .dropdown-menu .dropdown-item {
        color: #212529 !important;
    }

    nav.navbar .navbar-toggler {
        border-color: rgba(255, 255, 255, 0.35) !important;
    }

    nav.navbar .navbar-toggler-icon {
        filter: invert(1) brightness(1.6);
    }

    footer {
        position: relative;
        z-index: 1;
        background: transparent !important;
        color: rgba(255, 255, 255, 0.75) !important;
    }

    .conteudo-sobre-fundo {
        position: relative;
        z-index: 1;
    }

    .texto-sombra-fundo {
        text-shadow: 0 2px 12px rgba(0, 0, 0, 0.85);
    }

    /* Alerta superior para escalas pendentes de confirmação */
    .alerta-pendencia-topo {
        background: rgba(255, 248, 225, 0.97);
        border: 1px solid rgba(255, 193, 7, 0.65);
        border-left: 5px solid #f59e0b;
        color: #451a03;
        box-shadow: 0 10px 26px rgba(0, 0, 0, 0.32);
    }

    /* Barra horizontal de ações com alto contraste sobre o céu estrelado */
    .barra-acoes-rapidas {
        display: flex;
        flex-wrap: nowrap;
        gap: 0.5rem;
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
        scrollbar-width: none;
    }
    .barra-acoes-rapidas::-webkit-scrollbar {
        display: none;
    }
    .barra-acoes-rapidas .btn {
        white-space: nowrap;
        flex-shrink: 0;
        background-color: rgba(255, 255, 255, 0.96);
        border: 1px solid rgba(255, 255, 255, 0.25);
        color: #1e293b;
        font-weight: 500;
        transition: transform 0.15s ease, background-color 0.2s ease;
    }
    .barra-acoes-rapidas .btn:hover {
        background-color: #ffffff;
        transform: translateY(-1px);
    }

    /* Retângulo compacto do Aplicativo Kosmos */
    .card-app-compacto {
        display: inline-flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.85rem;
        max-width: 340px;
        background: rgba(255, 255, 255, 0.97);
        border: 1px solid rgba(255, 255, 255, 0.35);
        border-radius: 0.85rem;
        padding: 0.65rem 0.9rem;
        box-shadow: 0 10px 28px rgba(0, 0, 0, 0.35);
    }

    /* Cartões principais com sombra elevada sobre o fundo escuro */
    .card-escala {
        box-shadow: 0 10px 26px rgba(0, 0, 0, 0.32);
    }

    /* Bloco estilo calendário dentro do card da escala */
    .bloco-data-escala {
        min-width: 54px;
        background-color: #f1f5f9;
        border-radius: 0.65rem;
        padding: 0.35rem 0.5rem;
        text-align: center;
        line-height: 1.1;
    }

    /* Abas Próximas / Anteriores */
    .abas-escalas {
        background: rgba(255, 255, 255, 0.95);
        box-shadow: 0 8px 22px rgba(0, 0, 0, 0.3);
    }
    .abas-escalas .nav-link {
        color: #495057;
        font-weight: 600;
        font-size: 0.9rem;
        border-radius: 0.55rem;
        padding: 0.45rem 0.95rem;
    }
    .abas-escalas .nav-link.active {
        background-color: #0d6efd;
        color: #ffffff;
    }
    .abas-escalas .nav-link.active .badge {
        background-color: rgba(255, 255, 255, 0.25) !important;
        color: #ffffff !important;
    }
</style>

<!-- Fundo estrelado fixo -->
<div class="fundo-estrelado" aria-hidden="true"></div>

<div class="conteudo-sobre-fundo pb-4">
    <?php if ($flash): ?>
        <div class="alert alert-<?= $flash['tipo'] === 'sucesso' ? 'success' : 'danger' ?> rounded-3 shadow-sm mb-3">
            <?= e($flash['texto']) ?>
        </div>
    <?php endif; ?>

    <!-- Alerta no topo quando há escalas aguardando confirmação -->
    <?php if ($totalPendentes > 0): ?>
        <div class="alert alerta-pendencia-topo rounded-3 d-flex flex-wrap align-items-center justify-content-between gap-2 py-2 px-3 mb-3" role="alert">
            <div class="d-flex align-items-center gap-2 small">
                <svg class="text-warning flex-shrink-0" xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                    <path d="M8 16a2 2 0 0 0 2-2H6a2 2 0 0 0 2 2M8 1.918l-.797.161A4 4 0 0 0 4 6c0 .628-.134 2.197-.459 3.742-.16.767-.376 1.566-.663 2.258h10.244c-.287-.692-.502-1.49-.663-2.258C12.134 8.197 12 6.628 12 6a4 4 0 0 0-3.203-3.92zM14.22 12c.223.447.481.801.78 1H1c.299-.199.557-.553.78-1C2.68 10.2 3 6.88 3 6c0-2.42 1.72-4.44 4.005-4.901a1 1 0 1 1 1.99 0A5 5 0 0 1 13 6c0 .88.32 4.2 1.22 6"/>
                </svg>
                <span>
                    Você tem
                    <strong><?= $totalPendentes === 1 ? '1 escala' : $totalPendentes . ' escalas' ?></strong>
                    aguardando sua confirmação.
                </span>
            </div>
            <button
                type="button"
                onclick="irParaPrimeiraPendente()"
                class="btn btn-warning btn-sm fw-semibold rounded-3 px-3 py-1"
            >
                Confirmar agora
            </button>
        </div>
    <?php endif; ?>

    <!-- Cabeçalho: Título + Saudação + Barra Horizontal de Ícones + Retângulo Compacto do App -->
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-start gap-3 mb-4">
        <div class="w-100">
            <h1 class="h3 fw-bold text-white mb-1 texto-sombra-fundo">Minhas escalas</h1>
            <p class="text-light mb-3 texto-sombra-fundo">Olá, <strong><?= e($usuario['nome']) ?></strong>.</p>

            <!-- Barra horizontal com ícones logo abaixo da saudação -->
            <div class="barra-acoes-rapidas pb-1">
                <a href="bloqueios.php" class="btn btn-sm rounded-3 shadow-sm d-inline-flex align-items-center gap-1">
                    <svg class="text-secondary" xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                        <path d="M3.5 0a.5.5 0 0 1 .5.5V1h8V.5a.5.5 0 0 1 1 0V1h1a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2V3a2 2 0 0 1 2-2h1V.5a.5.5 0 0 1 .5-.5M1 4v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V4z"/>
                        <path d="M10.854 7.146a.5.5 0 0 1 0 .708l-3 3a.5.5 0 0 1-.708 0l-1.5-1.5a.5.5 0 1 1 .708-.708L7.5 9.793l2.646-2.647a.5.5 0 0 1 .708 0"/>
                    </svg>
                    Bloquear datas
                </a>

                <a href="sincronizar_calendario.php" class="btn btn-sm rounded-3 shadow-sm d-inline-flex align-items-center gap-1">
                    <svg class="text-success" xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                        <path fill-rule="evenodd" d="M8 3a5 5 0 1 0 4.546 2.914.5.5 0 0 1 .908-.417A6 6 0 1 1 8 2z"/>
                        <path d="M8 4.466V.534a.25.25 0 0 1 .41-.192l2.36 1.966c.12.1.12.284 0 .384L8.41 4.658A.25.25 0 0 1 8 4.466"/>
                    </svg>
                    Sincronizar Calendário
                </a>

                <button
                    type="button"
                    onclick="baixarImagemEscalas()"
                    class="btn btn-sm rounded-3 shadow-sm d-inline-flex align-items-center gap-1"
                >
                    <svg class="text-primary" xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                        <path d="M.5 9.9a.5.5 0 0 1 .5.5v2.5a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-2.5a.5.5 0 0 1 1 0v2.5a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2v-2.5a.5.5 0 0 1 .5-.5"/>
                        <path d="M7.646 11.854a.5.5 0 0 0 .708 0l3-3a.5.5 0 0 0-.708-.708L8.5 10.293V1.5a.5.5 0 0 0-1 0v8.793L5.354 8.146a.5.5 0 1 0-.708.708z"/>
                    </svg>
                    Salvar imagem
                </button>
            </div>
        </div>

        <!-- Retângulo compacto Aplicativo Kosmos -->
        <div class="card-app-compacto flex-shrink-0">
            <div>
                <div class="fw-bold text-dark small mb-0">Aplicativo Kosmos</div>
                <div class="text-muted" style="font-size: 0.76rem; line-height: 1.25;">
                    Receba avisos e confirme suas escalas no celular.
                </div>
            </div>
            <a href="app.php" class="btn btn-success btn-sm rounded-3 fw-semibold px-3 flex-shrink-0">
                Instalar
            </a>
        </div>
    </div>

    <!-- Abas no topo da lista: Próximas e Anteriores (uma por vez) -->
    <ul class="nav nav-pills p-1 rounded-3 d-inline-flex gap-1 mb-3 abas-escalas" role="tablist">
        <li class="nav-item" role="presentation">
            <button
                type="button"
                class="nav-link active d-inline-flex align-items-center gap-2"
                id="tab-btn-proximas"
                data-aba-alvo="painel-proximas"
                role="tab"
                aria-selected="true"
            >
                Próximas
                <span class="badge rounded-pill bg-secondary-subtle text-dark"><?= count($proximas) ?></span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button
                type="button"
                class="nav-link d-inline-flex align-items-center gap-2"
                id="tab-btn-anteriores"
                data-aba-alvo="painel-anteriores"
                role="tab"
                aria-selected="false"
            >
                Anteriores
                <span class="badge rounded-pill bg-secondary-subtle text-dark"><?= count($anteriores) ?></span>
            </button>
        </li>
    </ul>

    <!-- Painel 1: Próximas Escalas -->
    <div id="painel-proximas" class="painel-aba">
        <div id="area-exportar-escalas" class="rounded-3">
            <!-- Cabeçalho exibido apenas ao gerar a imagem para compartilhar -->
            <div id="cabecalho-imagem-escalas" class="d-none mb-3 pb-2 border-bottom">
                <div class="fw-bold text-dark h5 mb-0">Minhas Escalas · Kosmos</div>
                <div class="text-muted small">Voluntário: <?= e($usuario['nome']) ?></div>
            </div>

            <?php if (!$proximas): ?>
                <div class="card border-0 bg-white rounded-4 card-escala">
                    <div class="card-body text-center py-4 text-muted">
                        Você não tem escalas publicadas para os próximos dias.
                    </div>
                </div>
            <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($proximas as $es): ?>
                        <?php
                        $rotulo = $rotuloStatus[$es['status']] ?? [
                            'texto'  => $es['status'],
                            'classe' => 'secondary',
                            'borda'  => 'border-secondary'
                        ];

                        $timestamp = strtotime($es['data']);
                        $diaNumero = date('d', $timestamp);
                        $mesCurto  = $mesesCurtos[(int) date('n', $timestamp)] ?? '';
                        $diaSemana = $diasSemana[(int) date('w', $timestamp)];

                        $inicio = $es['data'] . ' ' . $es['hora_inicio'];
                        $fim    = $es['data'] . ' ' . $es['hora_fim'];

                        $linkGoogle = gerarLinkGoogleAgenda(
                            'Escala - ' . $es['departamento'],
                            $inicio,
                            $fim,
                            $es['igreja'],
                            "Evento: {$es['evento']}\nFunção: {$es['funcao']}"
                        );
                        ?>

                        <div class="col-12 col-md-6" <?= $es['status'] === 'ENVIADA' ? 'data-escala-pendente="1"' : '' ?>>
                            <div class="card h-100 bg-white border-0 border-start border-4 <?= e($rotulo['borda']) ?> rounded-3 card-escala">
                                <div class="card-body d-flex flex-column justify-content-between">
                                    <div>
                                        <!-- Topo do card: Bloco de Data + Título + Badge Status -->
                                        <div class="d-flex align-items-start gap-3 mb-2">
                                            <div class="bloco-data-escala flex-shrink-0">
                                                <div class="fw-bold fs-5 text-dark"><?= e($diaNumero) ?></div>
                                                <div class="text-uppercase fw-semibold text-primary" style="font-size: 0.68rem;">
                                                    <?= e($mesCurto) ?>
                                                </div>
                                            </div>

                                            <div class="flex-grow-1 min-w-0">
                                                <div class="d-flex justify-content-between align-items-start gap-2 flex-wrap">
                                                    <h3 class="h6 fw-bold text-dark mb-0"><?= e($es['evento']) ?></h3>
                                                    <span class="badge bg-<?= e($rotulo['classe']) ?> rounded-pill">
                                                        <?= e($rotulo['texto']) ?>
                                                    </span>
                                                </div>

                                                <div class="text-dark small mt-1">
                                                    <span class="text-capitalize"><?= e($diaSemana) ?></span> ·
                                                    <strong><?= e(substr($es['hora_inicio'], 0, 5)) ?> às <?= e(substr($es['hora_fim'], 0, 5)) ?></strong>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Detalhes: Departamento, Função e Igreja -->
                                        <p class="mb-3 text-muted small">
                                            <strong><?= e($es['departamento']) ?></strong>
                                            <?= !empty($es['funcao']) ? ' · ' . e($es['funcao']) : '' ?>
                                            · <?= e($es['igreja']) ?>
                                        </p>
                                    </div>

                                    <!-- Ações do voluntário (ocultas automaticamente ao salvar imagem) -->
                                    <div class="d-flex flex-column gap-2 pt-2 border-top border-light-subtle" data-html2canvas-ignore="true">
                                        <?php if ($es['status'] === 'ENVIADA'): ?>
                                            <form method="POST" class="w-100">
                                                <?= csrfCampo() ?>
                                                <input type="hidden" name="acao" value="confirmar">
                                                <input type="hidden" name="escala_id" value="<?= (int) $es['id'] ?>">
                                                <button type="submit" class="btn btn-success btn-sm w-100 py-2 fw-semibold rounded-3">
                                                    Confirmar presença
                                                </button>
                                            </form>
                                        <?php endif; ?>

                                        <div class="d-flex gap-2">
                                            <?php if ((int) $es['trocas_abertas'] > 0): ?>
                                                <span class="btn btn-info btn-sm text-dark disabled flex-fill rounded-3 opacity-100">
                                                    Troca em andamento
                                                </span>
                                            <?php else: ?>
                                                <a href="trocas.php?escala=<?= (int) $es['id'] ?>" class="btn btn-outline-primary btn-sm flex-fill rounded-3">
                                                    Pedir troca
                                                </a>
                                            <?php endif; ?>

                                            <a href="<?= e($linkGoogle) ?>" target="_blank" rel="noopener" class="btn btn-outline-success btn-sm flex-fill rounded-3">
                                                Google Agenda
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Painel 2: Escalas Anteriores -->
    <div id="painel-anteriores" class="painel-aba d-none">
        <?php if (!$anteriores): ?>
            <div class="card border-0 bg-white rounded-4 card-escala">
                <div class="card-body text-center py-4 text-muted">
                    Você ainda não possui histórico de escalas anteriores.
                </div>
            </div>
        <?php else: ?>
            <div class="list-group rounded-3 card-escala">
                <?php foreach ($anteriores as $es): ?>
                    <div class="list-group-item bg-white d-flex justify-content-between align-items-center gap-2 py-3">
                        <div>
                            <div class="fw-semibold text-dark"><?= e($es['evento']) ?></div>
                            <small class="text-muted">
                                <?= e($es['departamento']) ?>
                                <?= !empty($es['funcao']) ? ' · ' . e($es['funcao']) : '' ?>
                                · <?= e($es['igreja']) ?>
                            </small>
                        </div>
                        <span class="badge bg-light text-secondary border text-nowrap">
                            <?= e(dataBR($es['data'])) ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($ehAdmin): ?>
        <hr class="my-5 border-light opacity-25">
        <section class="mb-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h2 class="h5 fw-bold text-white mb-0 texto-sombra-fundo">Visão Geral de Eventos e Responsáveis</h2>
                <span class="badge bg-white text-dark shadow-sm">Acesso Administrativo</span>
            </div>

            <?php if ($eventosAdmin): ?>
                <!-- DESKTOP: Tabela tradicional com fundo branco sólido -->
                <div class="table-responsive d-none d-md-block bg-white rounded-3 card-escala overflow-hidden">
                    <table class="table table-striped table-bordered align-middle mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th>Data e Hora</th>
                                <th>Evento</th>
                                <?php if (($usuario['perfil'] ?? '') === 'ADMIN_GERAL'): ?>
                                    <th>Igreja</th>
                                <?php endif; ?>
                                <th>Escalados e Funções</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($eventosAdmin as $ev): ?>
                                <?php $listaResp = $responsaveis[(int) $ev['id']] ?? []; ?>
                                <tr>
                                    <td class="text-nowrap">
                                        <strong><?= e(dataBR($ev['data'])) ?></strong><br>
                                        <small class="text-muted">
                                            <?= e(substr($ev['hora_inicio'], 0, 5)) ?> - <?= e(substr($ev['hora_fim'], 0, 5)) ?>
                                        </small>
                                    </td>
                                    <td class="fw-semibold"><?= e($ev['nome']) ?></td>
                                    <?php if (($usuario['perfil'] ?? '') === 'ADMIN_GERAL'): ?>
                                        <td><?= e($ev['igreja']) ?></td>
                                    <?php endif; ?>
                                    <td>
                                        <?php if ($listaResp): ?>
                                            <div class="d-flex flex-wrap gap-1">
                                                <?php foreach ($listaResp as $item): ?>
                                                    <span class="badge bg-light text-dark border fw-normal py-1 px-2">
                                                        <strong><?= e($item['pessoa']) ?></strong> · <?= e($item['papel']) ?>
                                                    </span>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted small">Ninguém escalado</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- MOBILE (Android / iOS): Cartões verticais sem rolagem lateral -->
                <div class="d-md-none d-flex flex-column gap-3">
                    <?php foreach ($eventosAdmin as $ev): ?>
                        <?php
                        $listaResp = $responsaveis[(int) $ev['id']] ?? [];
                        $diaEv     = $diasSemana[(int) date('w', strtotime($ev['data']))];
                        ?>
                        <div class="card bg-white border-0 rounded-3 card-escala">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                    <h3 class="h6 fw-bold text-dark mb-0"><?= e($ev['nome']) ?></h3>
                                    <span class="badge bg-primary-subtle text-primary text-nowrap">
                                        <?= e(dataBR($ev['data'])) ?>
                                    </span>
                                </div>

                                <div class="text-muted small mb-2">
                                    <span class="text-capitalize"><?= e($diaEv) ?></span> ·
                                    <?= e(substr($ev['hora_inicio'], 0, 5)) ?> às <?= e(substr($ev['hora_fim'], 0, 5)) ?>
                                    <?php if (($usuario['perfil'] ?? '') === 'ADMIN_GERAL'): ?>
                                        · <strong><?= e($ev['igreja']) ?></strong>
                                    <?php endif; ?>
                                </div>

                                <div class="pt-2 border-top border-light-subtle">
                                    <?php if ($listaResp): ?>
                                        <div class="d-flex flex-wrap gap-1">
                                            <?php foreach ($listaResp as $item): ?>
                                                <span class="badge bg-light text-dark border fw-normal text-wrap text-start py-1 px-2">
                                                    <strong><?= e($item['pessoa']) ?></strong>
                                                    <span class="text-muted">- <?= e($item['papel']) ?></span>
                                                </span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-muted small">Ninguém escalado</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="card border-0 bg-white rounded-4 card-escala">
                    <div class="card-body text-center py-3 text-muted small">
                        Nenhum evento futuro cadastrado.
                    </div>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/html2canvas@1.4.1/dist/html2canvas.min.js"></script>

<script>
// Alternância entre as abas Próximas e Anteriores
(function () {
    const botoesAba = document.querySelectorAll('[data-aba-alvo]');
    const paineis = document.querySelectorAll('.painel-aba');

    botoesAba.forEach(function (botao) {
        botao.addEventListener('click', function () {
            const alvoId = botao.getAttribute('data-aba-alvo');

            botoesAba.forEach(function (b) {
                const ativo = b === botao;
                b.classList.toggle('active', ativo);
                b.setAttribute('aria-selected', String(ativo));
            });

            paineis.forEach(function (painel) {
                painel.classList.toggle('d-none', painel.id !== alvoId);
            });
        });
    });
})();

// Ativa a aba Próximas e rola suavemente até a primeira escala pendente
function irParaPrimeiraPendente() {
    const btnProximas = document.getElementById('tab-btn-proximas');
    if (btnProximas && !btnProximas.classList.contains('active')) {
        btnProximas.click();
    }

    const pendente = document.querySelector('[data-escala-pendente="1"]');
    if (pendente) {
        pendente.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
}

// Gerar imagem limpa apenas com as próximas escalas
function baixarImagemEscalas() {
    const btnProximas = document.getElementById('tab-btn-proximas');
    if (btnProximas && !btnProximas.classList.contains('active')) {
        btnProximas.click();
    }

    const area = document.getElementById('area-exportar-escalas');
    const cabecalho = document.getElementById('cabecalho-imagem-escalas');
    if (!area) return;

    if (cabecalho) cabecalho.classList.remove('d-none');
    area.classList.add('bg-white', 'p-3');

    html2canvas(area, { scale: 2, backgroundColor: '#ffffff' })
        .then(function (canvas) {
            const link = document.createElement('a');
            link.download = 'minhas-escalas.png';
            link.href = canvas.toDataURL('image/png');
            link.click();
        })
        .finally(function () {
            if (cabecalho) cabecalho.classList.add('d-none');
            area.classList.remove('bg-white', 'p-3');
        });
}
</script>

<?php include __DIR__ . '/includes/rodape.php'; ?>