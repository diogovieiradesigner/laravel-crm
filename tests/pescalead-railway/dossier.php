<?php

use App\Support\PescaleadDossier as D;
use Illuminate\Contracts\Console\Kernel;

try {
require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$viewRoot = '/var/www/html/packages/Webkul/Admin/src/Resources/views';
app('view')->getFinder()->addNamespace('admin', $viewRoot);
function check(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
$dm="Primeiro parágrafo.\n\nSegundo parágrafo.";
$lead=['id'=>78,'nome'=>'Ficha <script>alert(1)</script> {{ 7 * 7 }}', 'site'=>'https://example.test/site', 'instagram'=>'https://www.instagram.com/synthetic_a/', 'instagram_dados'=>['seguidores'=>8541], 'diag_curto'=>'Diagnóstico original', 'fontes'=>[['rotulo'=>'Site do perfil','url'=>'https://example.test/prova'],['rotulo'=>'Link inseguro','url'=>'javascript:alert(1)']], 'auditoria_landing'=>['oferta'=>'Oferta de teste','post'=>['url'=>'https://www.instagram.com/p/Synthetic/','observacao'=>'Publicação verificada'],'dm'=>$dm, 'revisao_visual'=>['url'=>'https://example.test/avaliacao','observacao'=>'Teste visual']], 'oportunidade_comercial'=>['tipo'=>'Landing nova','proximo'=>'Próxima ação']];
$lead['fontes'][] = ['rotulo'=>'Contato oficial','url'=>'https://wa.me/5511912345678'];
$lead['fontes'][] = ['rotulo'=>'Localização','url'=>'https://maps.app.goo.gl/teste'];
$history=['status'=>'Qualificado','hist'=>['Contato anterior para conferência']];
$raw=D::MARKER."\n".json_encode(['lead'=>$lead,'acompanhamento'=>$history,'instagram_entregas'=>[]]);
$d=D::fromDescription($raw,'[PL:78] Ficha');
$render=fn($stage)=>view('admin::leads.view.pescalead-dossier',['dossier'=>$d,'stageCode'=>$stage])->render();
$html=$render('prospect');
foreach (['Oportunidade comercial','Parecer de landing page','Acompanhamento','Fontes','8.541','Diagnóstico original','Próxima ação','DM Instagram · rascunho para revisão','Contato anterior para conferência',$dm,'https://example.test/prova'] as $needle) check(str_contains($html,$needle), 'Missing UI section: '.$needle);
check(str_contains($html,'v-pre') && str_contains($html,'&lt;script&gt;') && !str_contains($html,'<script>alert(1)</script>') && !str_contains($html,'href="javascript:'), 'Imported fields must render only as escaped text');
check(!str_contains($html, 'Registro original importado') && !str_contains($html, D::MARKER) && $d->raw === $raw, 'Do not mount raw import in the interface; preserve the original');
check(str_contains($html,'data-link-icon="instagram"') && str_contains($html,'data-link-icon="website"') && str_contains($html,'class="pl-source-link"'), 'Use visual link controls and leading icons');
check(str_contains($html, 'class="pl-channel-links"') && substr_count($html, 'data-link-icon="whatsapp"') === 2 && substr_count($html, 'data-link-icon="maps"') === 2, 'Source-derived contact and map shortcuts render in both sections');
check(D::linkIcon('https://wa.me.example.test/123') === 'website', 'Do not recognize impersonating hosts');
$closed=$render('lost');
check(str_contains($closed,'DM Instagram · histórico') && !str_contains($closed,'DM Instagram · rascunho para revisão'), 'Closed lead cannot show an outreach draft');
$compiler = app('blade.compiler');
$viewPath = $viewRoot.'/leads/view.blade.php';
$file = file_get_contents($viewPath);
$compiled = $compiler->compileString($file);
token_get_all($compiled, TOKEN_PARSE);
check(str_contains($compiled, 'Ficha Pescalead'), 'Full lead view did not compile the dossier tab');
$before = preg_replace('/@php\s+(\$pescaleadDossier = [^;]+);\s+@endphp/', '@php($1)', $file, 1, $replaced);
check($replaced === 1, 'Regression fixture must reconstruct the former template');
try {
    token_get_all($compiler->compileString($before), TOKEN_PARSE);
    throw new RuntimeException('Former template unexpectedly compiled');
} catch (ParseError $e) {
    echo "Regressão 500 reproduzida no Blade antigo e corrigida no atual\n";
}
$leadSource = $file;
$activitySource = file_get_contents($viewRoot.'/components/activities/index.blade.php');
check(str_contains($leadSource, ':compact-navigation=') && str_contains($leadSource, 'pl-dossier-left'), 'Compact layout must be opt-in on the imported lead view');
check(str_contains($activitySource, "['description', 'all', 'note']") && str_contains($activitySource, 'overflowTabs') && str_contains($activitySource, 'v-else'), 'Keep three primary tabs, a secondary menu and the normal timeline');
token_get_all($compiler->compileString($activitySource), TOKEN_PARSE);
$board = file_get_contents($viewRoot.'/leads/index/kanban.blade.php');
$compiledBoard = $compiler->compileString($board);
token_get_all($compiledBoard, TOKEN_PARSE);
check(str_contains($board, 'handle=".pl-card-open"') && preg_match('/<\/a>\s*<nav[^>]*class="pl-card-links"/', $board) === 1, 'Card links must be separate from the draggable opportunity link');
$leadModel = \Webkul\Lead\Models\Lead::findOrFail(1);
$leadModel->title = '[PL:78] Test board';
$leadModel->description = $raw;
$request = \Illuminate\Http\Request::create('/admin/leads/get');
$request->setRouteResolver(fn () => (new \Illuminate\Routing\Route(['GET'], 'admin/leads/get', fn () => null))->name('admin.leads.get'));
$card = (new \Webkul\Admin\Http\Resources\LeadResource($leadModel))->resolve($request);
check($card['pescalead_links'] === ['instagram'=>'https://www.instagram.com/synthetic_a/', 'website'=>'https://example.test/site','whatsapp'=>'https://wa.me/5511912345678','maps'=>'https://maps.app.goo.gl/teste'], 'Kanban returns only confirmed channel destinations from the dossier');
check(!str_contains(json_encode($card, JSON_THROW_ON_ERROR), D::MARKER) && !isset($card['description']), 'Do not put the raw description in the Kanban response');
$leadModel->description = 'Lead comum';
check(!(new \Webkul\Admin\Http\Resources\LeadResource($leadModel))->resolve($request)['pescalead_links'], 'No shortcuts without a source');
$db = \Illuminate\Support\Facades\DB::class;
$timeline = new class {
    use \Webkul\Admin\Traits\HandlesActivityTimeline;
    protected function timelinePivot(): array { return ['table'=>'lead_activities','foreign'=>'lead_id']; }
    public function rows(string $type, int $page = 1) { return $this->timelineReferences(1, $type)->paginate(10, ['*'], 'page', $page); }
};
$db::beginTransaction();
try {
    $recorded = [];
    foreach (array_merge(array_fill(0, 6, ['call','meeting']), [['system','lunch','note']]) as $types) {
        foreach ($types as $type) {
            $id = $db::table('activities')->insertGetId(['type'=>$type,'user_id'=>1,'created_at'=>'2026-01-01 00:00:00']);
            $db::table('lead_activities')->insert(['activity_id'=>$id,'lead_id'=>1]);
            $recorded[$type][] = $id;
        }
    }
    $page1 = $timeline->rows('interactions'); $page2 = $timeline->rows('interactions', 2);
    $actual = $page1->getCollection()->concat($page2->getCollection())->pluck('ref_id')->map(fn ($id)=>(int)$id)->all();
    $expected = array_merge($recorded['call'], $recorded['meeting']); rsort($expected);
    check($page1->total() === 12 && $page1->count() === 10 && $page2->count() === 2 && $actual === $expected, 'Paginate meetings and calls together in chronological order');
    $historyIds = $timeline->rows('all')->getCollection()->pluck('ref_id')->map(fn ($id)=>(int)$id)->all();
    check(in_array($recorded['system'][0], $historyIds, true) && in_array($recorded['lunch'][0], $historyIds, true) && in_array($recorded['note'][0], $historyIds, true), 'Preserve audit and existing activity types in the general timeline');
} finally {
    $db::rollBack();
}
$activityForm = file_get_contents($viewRoot.'/components/activities/actions/activity.blade.php');
token_get_all($compiler->compileString($activityForm), TOKEN_PARSE);
echo "Atividades: consultas agrupadas, paginadas e sem perda de histórico\n";
echo "Ficha: Blade renderizado, dados escapados, abas e mensagem conferidos\n";
echo "Kanban: atalhos separados e dados mínimos conferidos\n";
} catch (Throwable $e) {
    fwrite(STDERR, (string) $e . PHP_EOL);
    exit(1);
}
