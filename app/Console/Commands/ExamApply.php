<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

class ExamApply extends Command
{
    protected $signature = 'exam:apply {spec : Path to exam.json}
        {--fresh : Run migrate:fresh --seed after generation}
        {--force : Overwrite generated files without asking}';

    protected $description = 'Generate exam scaffold from exam.json (migrations/models/controllers/views/routes), keeping auth intact';

    private Filesystem $fs;
    private string $migStamp = '';
    private int $migSeq = 0;

    public function __construct()
    {
        parent::__construct();
        $this->fs = new Filesystem();
    }

    public function handle(): int
    {
        $specPath = $this->argument('spec');
        if (!$this->fs->exists($specPath)) {
            $this->error("Spec not found: $specPath");
            return self::FAILURE;
        }

        $spec = json_decode($this->fs->get($specPath), true);
        if (!is_array($spec)) {
            $this->error("Invalid JSON in $specPath");
            return self::FAILURE;
        }

        $this->validateSpec($spec);

        // 1) ensure routes markers exist (auto-add if missing)
        $this->ensureRoutesMarkers();

        // 2) clean previously generated scaffold (tracked)
        $this->cleanPreviousGeneration();

        // 3) remove old domain migrations based on tables from spec (fix "table already exists")
        $this->cleanDomainMigrationsFromSpec($spec);

        // 4) generate everything
        $generated = ['files' => []];

        $this->generateConfig($spec, $generated);
        $this->generateSeeders($spec, $generated);
        $this->patchDatabaseSeeder(); // user-owned file, not in manifest
        $this->migStamp = date('Y_m_d_His');
        $this->migSeq = 0;
        $this->generateMigrations($spec, $generated);
        $this->generateModels($spec, $generated);
        $this->generateControllers($spec, $generated);
        $this->generateViews($spec, $generated);

        $this->patchRoutes($spec);
        $this->saveManifest($generated);

        $this->info("✅ Generated successfully.");

        if ($this->option('fresh')) {
            $this->info("Running: php artisan migrate:fresh --seed");
            $this->call('migrate:fresh', ['--seed' => true]);
        }

        $this->info("Done. Next: php artisan serve");
        return self::SUCCESS;
    }

    // -------------------- VALIDATION --------------------

    private function validateSpec(array $spec): void
    {
        if (!isset($spec['app']) || !is_array($spec['app'])) {
            $this->error("Spec missing: app");
            exit(self::FAILURE);
        }
        if (!isset($spec['entities']) || !is_array($spec['entities'])) {
            $this->error("Spec missing: entities");
            exit(self::FAILURE);
        }
        if (!isset($spec['entities']['order'])) {
            $this->error("Spec must contain entities.order");
            exit(self::FAILURE);
        }
        if (!array_key_exists('catalog', $spec['entities'])) {
            $this->error("Spec must contain entities.catalog (set null if no catalog)");
            exit(self::FAILURE);
        }
        // status is optional
    }

    // -------------------- MANIFEST / CLEANUP --------------------

    private function manifestPath(): string
    {
        return base_path('.exam/generated.json');
    }

    private function cleanPreviousGeneration(): void
    {
        $path = $this->manifestPath();
        if (!$this->fs->exists($path)) {
            return;
        }

        $data = json_decode($this->fs->get($path), true);
        if (!is_array($data) || empty($data['files'])) {
            return;
        }

        foreach ($data['files'] as $file) {
            $abs = base_path($file);
            if ($this->fs->exists($abs)) {
                $this->fs->delete($abs);
            }
        }

        // remove empty dirs
        $dirs = [
            app_path('Http/Controllers/Exam'),
            resource_path('views/exam'),
            app_path('Models/Exam'), // (reserved if you extend later)
            database_path('seeders/Exam'),
            base_path('.exam'),
        ];
        foreach ($dirs as $d) {
            if ($this->fs->isDirectory($d)) {
                // only delete if empty-ish (best effort)
                $files = $this->fs->allFiles($d);
                if (count($files) === 0) {
                    $this->fs->deleteDirectory($d);
                }
            }
        }

        // remove manifest itself
        if ($this->fs->exists($path)) {
            $this->fs->delete($path);
        }

        $this->info("🧹 Cleaned previous generated scaffold.");
    }

    private function saveManifest(array $generated): void
    {
        $dir = base_path('.exam');
        if (!$this->fs->isDirectory($dir)) {
            $this->fs->makeDirectory($dir, 0755, true);
        }
        $this->fs->put($this->manifestPath(), json_encode($generated, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    private function writeFile(string $relPath, string $content, array &$generated): void
    {
        $abs = base_path($relPath);
        $dir = dirname($abs);
        if (!$this->fs->isDirectory($dir)) {
            $this->fs->makeDirectory($dir, 0755, true);
        }

        if ($this->fs->exists($abs) && !$this->option('force')) {
            $this->warn("File exists (use --force to overwrite): $relPath");
            return;
        }

        $this->fs->put($abs, $content);
        $generated['files'][] = $relPath;
    }

    private function cleanDomainMigrationsFromSpec(array $spec): void
    {
        $tablesInSpec = [];

        foreach (['order', 'catalog', 'status'] as $k) {
            $t = $spec['entities'][$k]['table'] ?? null;
            if ($t)
                $tablesInSpec[] = $t;
        }

        // 1) Удаляем миграции таблиц из spec (старые версии)
        foreach ($tablesInSpec as $table) {
            foreach (glob(database_path("migrations/*_create_{$table}_table.php")) as $file) {
                @unlink($file);
            }
        }

        // 2) Удаляем "наследие" базового проекта, если оно не в spec
        $legacy = ['tours', 'statuses'];
        foreach ($legacy as $table) {
            if (!in_array($table, $tablesInSpec, true)) {
                foreach (glob(database_path("migrations/*_create_{$table}_table.php")) as $file) {
                    @unlink($file);
                }
            }
        }

        $this->info("🧹 Removed old domain migrations: " . implode(', ', array_merge($tablesInSpec, $legacy)));
    }


    // -------------------- ROUTES MARKERS --------------------

    private function ensureRoutesMarkers(): void
    {
        $routesPath = base_path('routes/web.php');
        if (!$this->fs->exists($routesPath)) {
            $this->error("routes/web.php not found");
            exit(self::FAILURE);
        }

        $content = $this->fs->get($routesPath);

        $start = '// EXAM-GEN START';
        $end = '// EXAM-GEN END';

        if (Str::contains($content, $start) && Str::contains($content, $end)) {
            return;
        }

        $content .= "\n\n{$start}\n// (this block is managed by exam:apply, do not edit manually)\n{$end}\n";
        $this->fs->put($routesPath, $content);

        $this->info("✅ Added EXAM-GEN markers to routes/web.php");
    }

    private function replaceBetweenMarkers(string $content, string $startMarker, string $endMarker, string $replacementBlock): string
    {
        $pattern = '/' . preg_quote($startMarker, '/') . '.*?' . preg_quote($endMarker, '/') . '/s';
        return preg_replace($pattern, $replacementBlock, $content, 1);
    }

    // -------------------- CONFIG --------------------

    private function generateConfig(array $spec, array &$generated): void
    {
        $app = $spec['app'];

        $cfg = [
            'title' => $app['title'] ?? 'Портал услуг',
            'ui_preset' => (int) ($app['ui_preset'] ?? 0),
            'route_prefix' => (string) ($app['route_prefix'] ?? ''),
            'payments' => $app['payments'] ?? ['Наличные', 'Банковская карта', 'Безналичный расчёт'],
        ];

        $php = "<?php\n\nreturn " . var_export($cfg, true) . ";\n";
        $this->writeFile('config/exam.php', $php, $generated);
    }

    // -------------------- SEEDERS --------------------

    private function generateSeeders(array $spec, array &$generated): void
    {
        $app = $spec['app'];
        $adminLogin = $app['admin_login'] ?? 'admin';
        $adminPass = $app['admin_password'] ?? 'admin2025';

        $adminSeeder = <<<PHP
<?php

namespace Database\\Seeders\\Exam;

use Illuminate\\Database\\Seeder;
use Illuminate\\Support\\Facades\\Hash;
use App\\Models\\User;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(
            ['login' => '{$adminLogin}'],
            [
                'name' => 'Admin',
                'lastname' => 'Admin',
                'middlename' => '',
                'tel' => '+70000000000',
                'email' => 'admin@example.com',
                'role' => 'admin',
                'password' => Hash::make('{$adminPass}'),
            ]
        );
    }
}
PHP;

        $this->writeFile('database/seeders/Exam/AdminSeeder.php', $adminSeeder, $generated);

        // catalog seeder (optional)
        $catalog = $spec['entities']['catalog'] ?? null;
        if (!empty($catalog) && !empty($catalog['seed']) && is_array($catalog['seed'])) {
            $model = $catalog['name'];
            $items = $catalog['seed'];

            $insert = var_export($items, true);

            $catalogSeeder = <<<PHP
<?php

namespace Database\\Seeders\\Exam;

use Illuminate\\Database\\Seeder;
use App\\Models\\{$model};

class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        {$model}::query()->delete();
        {$model}::insert({$insert});
    }
}
PHP;

            $this->writeFile('database/seeders/Exam/CatalogSeeder.php', $catalogSeeder, $generated);
        }

        // status seeder (optional)
        $status = $spec['entities']['status'] ?? null;
        if (!empty($status) && !empty($status['seed']) && is_array($status['seed'])) {
            $model = $status['name'];
            $items = $status['seed'];
            $insert = var_export($items, true);

            $statusSeeder = <<<PHP
<?php

namespace Database\\Seeders\\Exam;

use Illuminate\\Database\\Seeder;
use App\\Models\\{$model};

class StatusSeeder extends Seeder
{
    public function run(): void
    {
        {$model}::query()->delete();
        {$model}::insert({$insert});
    }
}
PHP;

            $this->writeFile('database/seeders/Exam/StatusSeeder.php', $statusSeeder, $generated);
        }
    }

    private function patchDatabaseSeeder(): void
    {
        $dbSeederPath = database_path('seeders/DatabaseSeeder.php');
        if (!$this->fs->exists($dbSeederPath)) {
            $this->warn("DatabaseSeeder.php not found, skip patch.");
            return;
        }

        $content = $this->fs->get($dbSeederPath);

        $markerStart = "// EXAM-SEED START";
        $markerEnd = "// EXAM-SEED END";

        $block = $markerStart . "\n" .
            "        \$this->call(\\Database\\Seeders\\Exam\\AdminSeeder::class);\n" .
            "        if (class_exists(\\Database\\Seeders\\Exam\\CatalogSeeder::class)) {\n" .
            "            \$this->call(\\Database\\Seeders\\Exam\\CatalogSeeder::class);\n" .
            "        }\n" .
            "        if (class_exists(\\Database\\Seeders\\Exam\\StatusSeeder::class)) {\n" .
            "            \$this->call(\\Database\\Seeders\\Exam\\StatusSeeder::class);\n" .
            "        }\n" .
            "        return; // ✅ останавливаем старые сидеры ниже\n" .
            $markerEnd;


        if (Str::contains($content, $markerStart) && Str::contains($content, $markerEnd)) {
            $content = $this->replaceBetweenMarkers($content, $markerStart, $markerEnd, $block);
        } else {
            // insert right after run() opening brace
            $content = preg_replace(
                "/public function run\\(\\): void\\s*\\{/",
                "public function run(): void\n    {\n\n{$block}\n",
                $content,
                1
            );
        }

        $this->fs->put($dbSeederPath, $content);
        $this->info("Patched DatabaseSeeder (EXAM-SEED block).");
    }

    // -------------------- MIGRATIONS --------------------

    private function generateMigrations(array $spec, array &$generated): void
    {
        $entities = $spec['entities'];

        // ✅ Сначала создаём таблицы, на которые ссылаются FK:
        if (!empty($entities['catalog'])) {
            $this->writeMigrationFromEntity($entities['catalog'], $generated);
        }

        if (!empty($entities['status'])) {
            $this->writeMigrationFromEntity($entities['status'], $generated);
        }

        // ✅ И только потом — orders (там foreign keys)
        $this->writeMigrationFromEntity($entities['order'], $generated);
    }


    private function writeMigrationFromEntity(array $entity, array &$generated): void
    {
        $table = $entity['table'];
        $fields = $entity['fields'] ?? [];

        // unique-ish timestamp to avoid same-second collisions
        if ($this->migStamp === '') {
            $this->migStamp = date('Y_m_d_His');
        }
        $seq = str_pad((string) (++$this->migSeq), 2, '0', STR_PAD_LEFT);
        $filename = "{$this->migStamp}_{$seq}_create_{$table}_table.php";


        $lines = [];
        $lines[] = "\$table->id();";

        foreach ($fields as $f) {
            $lines[] = $this->fieldToMigrationLine($f);
        }

        $lines[] = "\$table->timestamps();";

        $body = implode("\n            ", $lines);

        $php = <<<PHP
<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
    Schema::create('{$table}', function (Blueprint \$table) {
        \$table->engine = 'InnoDB';
        {$body}
    });

    }

    public function down(): void
    {
        Schema::dropIfExists('{$table}');
    }
};
PHP;

        $this->writeFile("database/migrations/{$filename}", $php, $generated);
    }

    private function fieldToMigrationLine(array $f): string
    {
        $name = $f['name'];
        $type = $f['type'];

        $line = '';

        if ($type === 'foreignId') {
            $fkTable = $f['references'] ?? null;
            if (!$fkTable) {
                $this->error("foreignId field {$name} must have 'references' (table name)");
                exit(self::FAILURE);
            }
            $line = "\$table->foreignId('{$name}')->constrained('{$fkTable}')";
        } elseif ($type === 'enum') {
            $values = $f['values'] ?? [];
            $vals = implode("', '", array_map('strval', $values));
            $line = "\$table->enum('{$name}', ['{$vals}'])";
        } elseif ($type === 'decimal') {
            $precision = $f['precision'] ?? 10;
            $scale = $f['scale'] ?? 2;
            $line = "\$table->decimal('{$name}', {$precision}, {$scale})";
        } else {
            $line = "\$table->{$type}('{$name}')";
        }

        if (!empty($f['nullable'])) {
            $line .= "->nullable()";
        }
        if (!empty($f['unique'])) {
            $line .= "->unique()";
        }
        if (array_key_exists('default', $f)) {
            $def = var_export($f['default'], true);
            $line .= "->default({$def})";
        }

        return $line . ";";
    }

    // -------------------- MODELS --------------------

    private function generateModels(array $spec, array &$generated): void
    {
        $entities = $spec['entities'];

        $this->writeModel($entities['order'], $generated);

        if (!empty($entities['catalog'])) {
            $this->writeModel($entities['catalog'], $generated);
        }
        if (!empty($entities['status'])) {
            $this->writeModel($entities['status'], $generated);
        }
    }

    private function writeModel(array $entity, array &$generated): void
    {
        $name = $entity['name'];
        $table = $entity['table'];
        $fields = $entity['fields'] ?? [];

        $fillable = [];
        foreach ($fields as $f) {
            $fillable[] = $f['name'];
        }
        $fillablePhp = implode(",\n        ", array_map(fn($x) => "'$x'", $fillable));

        $rels = [];
        foreach ($fields as $f) {
            if (($f['type'] ?? '') === 'foreignId') {
                $fkTable = $f['references'] ?? '';
                $method = Str::camel(Str::before($f['name'], '_id'));
                $model = Str::studly(Str::singular($fkTable));
                $rels[] = <<<PHP

    public function {$method}()
    {
        return \$this->belongsTo(\\App\\Models\\{$model}::class);
    }
PHP;
            }
        }
        $relsPhp = implode("\n", $rels);

        $php = <<<PHP
<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;

class {$name} extends Model
{
    protected \$table = '{$table}';

    protected \$fillable = [
        {$fillablePhp}
    ];
{$relsPhp}
}
PHP;

        $this->writeFile("app/Models/{$name}.php", $php, $generated);
    }

    // -------------------- CONTROLLERS --------------------

    private function generateControllers(array $spec, array &$generated): void
    {
        $entities = $spec['entities'];
        $order = $entities['order'];
        $catalog = $entities['catalog'] ?? null;

        $orderModel = $order['name'];
        $hasCatalog = !empty($catalog);
        $catalogModel = $hasCatalog ? $catalog['name'] : null;
        $catalogTable = $hasCatalog ? $catalog['table'] : null;

        // detect FK column to catalog inside order fields
        $orderFields = $order['fields'] ?? [];
        $catalogFk = null;
        if ($hasCatalog) {
            foreach ($orderFields as $f) {
                if (($f['type'] ?? '') === 'foreignId' && ($f['references'] ?? null) === $catalogTable) {
                    $catalogFk = $f['name'];
                    break;
                }
            }
            if (!$catalogFk) {
                $catalogFk = Str::snake($catalogModel) . '_id';
            }
        }

        $orderController = $this->orderControllerTemplate($spec, $orderModel, $catalogModel, $catalogFk);
        $this->writeFile("app/Http/Controllers/Exam/OrderController.php", $orderController, $generated);

        $adminController = $this->adminControllerTemplate($spec, $orderModel);
        $this->writeFile("app/Http/Controllers/Exam/AdminController.php", $adminController, $generated);
    }

    private function buildValidationRules(array $orderFields): array
    {
        // basic mapping (you can extend later)
        $rules = [];
        foreach ($orderFields as $f) {
            $name = $f['name'];
            $type = $f['type'];

            // user_id always from Auth
            if ($name === 'user_id')
                continue;

            $r = [];
            $r[] = empty($f['nullable']) ? 'required' : 'nullable';

            switch ($type) {
                case 'string':
                case 'text':
                    $r[] = 'string';
                    break;
                case 'integer':
                    $r[] = 'integer';
                    break;
                case 'date':
                    $r[] = 'date';
                    break;
                case 'time':
                    $r[] = 'date_format:H:i';
                    break;
                case 'foreignId':
                    $r[] = 'integer';
                    break;
                default:
                    // fallback
                    break;
            }

            if ($name === 'count') {
                $r[] = 'min:1';
            }

            $rules[$name] = $r;
        }
        return $rules;
    }

    private function orderControllerTemplate(array $spec, string $orderModel, ?string $catalogModel, ?string $catalogFk): string
    {
        $entities = $spec['entities'];
        $orderFields = $entities['order']['fields'] ?? [];

        $rules = $this->buildValidationRules($orderFields);
        $rulesPhp = var_export($rules, true);

        $hasCatalog = !empty($catalogModel);

        $useCatalog = $hasCatalog ? "use App\\Models\\{$catalogModel};\n" : "";
        $createSig = $hasCatalog ? "public function create({$catalogModel} \$item)" : "public function create()";
        $createReturn = $hasCatalog ? "return view('exam.order.create', ['item' => \$item]);" : "return view('exam.order.create');";

        $storeSig = $hasCatalog ? "public function store(Request \$request, {$catalogModel} \$item)" : "public function store(Request \$request)";
        $storeCatalogLine = $hasCatalog ? "\$data['{$catalogFk}'] = \$item->id;" : "";

        return <<<PHP
<?php

namespace App\\Http\\Controllers\\Exam;

use App\\Http\\Controllers\\Controller;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\Auth;
use App\\Models\\{$orderModel};
{$useCatalog}

class OrderController extends Controller
{
    public function dashboard()
    {
        \$orders = {$orderModel}::query()
            ->where('user_id', Auth::id())
            ->latest()
            ->get();

        return view('exam.dashboard', compact('orders'));
    }

    {$createSig}
    {
        {$createReturn}
    }

    {$storeSig}
    {
        \$rules = {$rulesPhp};

        \$data = \$request->validate(\$rules);

        \$data['user_id'] = Auth::id();
        {$storeCatalogLine}

        {$orderModel}::create(\$data);

        return redirect()->route('exam.dashboard')->with('success', 'Заявка принята!');
    }
}
PHP;
    }

    private function adminControllerTemplate(array $spec, string $orderModel): string
    {
        // Simple "all orders" list. Extend later for status updates.
        return <<<PHP
<?php

namespace App\\Http\\Controllers\\Exam;

use App\\Http\\Controllers\\Controller;
use App\\Models\\{$orderModel};

class AdminController extends Controller
{
    public function index()
    {
        \$orders = {$orderModel}::query()
            ->latest()
            ->get();

        return view('exam.admin.index', compact('orders'));
    }
}
PHP;
    }

    // -------------------- VIEWS / UI PRESETS --------------------

    private function generateViews(array $spec, array &$generated): void
    {
        $title = $spec['app']['title'] ?? 'Портал услуг';

        // Component: ExamLayout (choose layout by config('exam.ui_preset'))
        $component = <<<PHP
<?php

namespace App\\View\\Components;

use Illuminate\\View\\Component;

class ExamLayout extends Component
{
    public function render()
    {
        \$p = (int) config('exam.ui_preset', 0);
        return view("exam.layouts.p{\$p}");
    }
}
PHP;
        $this->writeFile('app/View/Components/ExamLayout.php', $component, $generated);

        // Layout presets p0..p3
        $this->writeFile('resources/views/exam/layouts/p0.blade.php', $this->layoutPreset0($title), $generated);
        $this->writeFile('resources/views/exam/layouts/p1.blade.php', $this->layoutPreset1($title), $generated);
        $this->writeFile('resources/views/exam/layouts/p2.blade.php', $this->layoutPreset2($title), $generated);
        $this->writeFile('resources/views/exam/layouts/p3.blade.php', $this->layoutPreset3($title), $generated);

        // Pages
        $hasCatalog = !empty($spec['entities']['catalog']);
        $catalogModel = $hasCatalog ? $spec['entities']['catalog']['name'] : null;

        $catalogFields = $hasCatalog ? ($spec['entities']['catalog']['fields'] ?? []) : [];
        $priceField = $this->detectPriceField($catalogFields); // price or cost

        $orderFields = $spec['entities']['order']['fields'] ?? [];
        $form = $this->orderFormBlade($spec, $orderFields, $hasCatalog);

        $home = $hasCatalog
            ? $this->homeCatalogBlade($title, $catalogModel, $priceField)
            : $this->homeNoCatalogBlade($title);

        $dashboard = $this->dashboardBlade($hasCatalog, $priceField);
        $admin = $this->adminBlade($hasCatalog, $priceField);

        $this->writeFile('resources/views/exam/home.blade.php', $home, $generated);
        $this->writeFile('resources/views/exam/order/create.blade.php', $form, $generated);
        $this->writeFile('resources/views/exam/dashboard.blade.php', $dashboard, $generated);
        $this->writeFile('resources/views/exam/admin/index.blade.php', $admin, $generated);
    }

    private function detectPriceField(array $catalogFields): ?string
    {
        $names = array_map(fn($f) => $f['name'] ?? '', $catalogFields);
        if (in_array('price', $names, true))
            return 'price';
        if (in_array('cost', $names, true))
            return 'cost';
        return null;
    }

    private function layoutPreset0(string $title): string
    {
        return <<<BLADE
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{$title}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-gray-50 text-gray-900">
<div class="max-w-6xl mx-auto p-4">
    <nav class="flex items-center justify-between py-3">
        <a href="{{ route('exam.home') }}" class="font-semibold text-lg">{$title}</a>
        <div class="flex gap-4 text-sm">
            @auth
                <a class="underline" href="{{ route('exam.dashboard') }}">ЛК</a>
                <a class="underline" href="{{ route('exam.admin') }}">Админ</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="underline">Выйти</button>
                </form>
            @else
                <a class="underline" href="{{ route('login') }}">Вход</a>
                <a class="underline" href="{{ route('register') }}">Регистрация</a>
            @endauth
        </div>
    </nav>

    @if(session('success'))
        <div class="p-3 mb-3 bg-green-100 border border-green-200 rounded">{{ session('success') }}</div>
    @endif

    <div class="py-2">
        {{ \$slot }}
    </div>
</div>
</body>
</html>
BLADE;
    }

    private function layoutPreset1(string $title): string
    {
        return <<<BLADE
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{$title}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-950 text-slate-50">
<div class="max-w-6xl mx-auto p-4">
    <div class="rounded-2xl bg-slate-900 border border-slate-800 p-4">
        <nav class="flex items-center justify-between">
            <a href="{{ route('exam.home') }}" class="font-semibold text-lg">{$title}</a>
            <div class="flex gap-4 text-sm">
                @auth
                    <a class="underline" href="{{ route('exam.dashboard') }}">ЛК</a>
                    <a class="underline" href="{{ route('exam.admin') }}">Админ</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="underline">Выйти</button>
                    </form>
                @else
                    <a class="underline" href="{{ route('login') }}">Вход</a>
                    <a class="underline" href="{{ route('register') }}">Регистрация</a>
                @endauth
            </div>
        </nav>

        @if(session('success'))
            <div class="p-3 mt-4 bg-emerald-950 border border-emerald-900 rounded">{{ session('success') }}</div>
        @endif

        <div class="py-4">
            {{ \$slot }}
        </div>
    </div>
</div>
</body>
</html>
BLADE;
    }

    private function layoutPreset2(string $title): string
    {
        return <<<BLADE
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{$title}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-white text-gray-900">
<header class="border-b">
    <div class="max-w-6xl mx-auto p-4 flex items-center justify-between">
        <a href="{{ route('exam.home') }}" class="font-bold text-xl">{$title}</a>
        <div class="flex gap-4 text-sm">
            @auth
                <a class="underline" href="{{ route('exam.dashboard') }}">ЛК</a>
                <a class="underline" href="{{ route('exam.admin') }}">Админ</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="underline">Выйти</button>
                </form>
            @else
                <a class="underline" href="{{ route('login') }}">Вход</a>
                <a class="underline" href="{{ route('register') }}">Регистрация</a>
            @endauth
        </div>
    </div>
</header>

<main class="max-w-6xl mx-auto p-4">
    @if(session('success'))
        <div class="p-3 mb-3 bg-green-100 border border-green-200 rounded">{{ session('success') }}</div>
    @endif
    {{ \$slot }}
</main>
</body>
</html>
BLADE;
    }

    private function layoutPreset3(string $title): string
    {
        return <<<BLADE
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{$title}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-gray-100 text-gray-900">
<div class="max-w-7xl mx-auto p-4">
    <div class="grid grid-cols-12 gap-4">
        <aside class="col-span-12 md:col-span-3">
            <div class="bg-white border rounded p-4">
                <div class="font-semibold text-lg mb-3">{$title}</div>
                <div class="space-y-2 text-sm">
                    <a class="underline block" href="{{ route('exam.home') }}">Главная</a>
                    @auth
                        <a class="underline block" href="{{ route('exam.dashboard') }}">ЛК</a>
                        <a class="underline block" href="{{ route('exam.admin') }}">Админ</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button class="underline">Выйти</button>
                        </form>
                    @else
                        <a class="underline block" href="{{ route('login') }}">Вход</a>
                        <a class="underline block" href="{{ route('register') }}">Регистрация</a>
                    @endauth
                </div>
            </div>
        </aside>
        <main class="col-span-12 md:col-span-9">
            @if(session('success'))
                <div class="p-3 mb-3 bg-green-100 border border-green-200 rounded">{{ session('success') }}</div>
            @endif
            <div class="bg-white border rounded p-4">
                {{ \$slot }}
            </div>
        </main>
    </div>
</div>
</body>
</html>
BLADE;
    }

    private function homeNoCatalogBlade(string $title): string
    {
        return <<<BLADE
<x-exam-layout>
    <h1 class="text-2xl font-semibold mb-2">{$title}</h1>
    <p class="text-gray-600 mb-4">Портал готов. Добавь поля заявки в exam.json и форму автоматически появится.</p>

    @auth
        <a class="inline-block px-4 py-2 rounded bg-black text-white" href="{{ route('exam.order.create.noitem') }}">Подать заявку</a>
    @else
        <p class="text-sm">Чтобы подать заявку — войди в аккаунт.</p>
    @endauth
</x-exam-layout>
BLADE;
    }

    private function homeCatalogBlade(string $title, string $catalogModel, ?string $priceField): string
    {
        $priceCol = $priceField ? "<div class=\"text-sm text-gray-600\">Цена: {{ \$it->{$priceField} }}</div>" : "";

        return <<<BLADE
<x-exam-layout>
    <h1 class="text-2xl font-semibold mb-4">{$title}</h1>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        @foreach(\\App\\Models\\{$catalogModel}::query()->get() as \$it)
            <div class="border rounded p-4 bg-white">
                <div class="font-semibold">{{ \$it->title ?? ('#' . \$it->id) }}</div>
                {$priceCol}

                <div class="mt-3">
                    @auth
                        <a class="inline-block px-3 py-2 rounded bg-black text-white text-sm"
                           href="{{ route('exam.order.create', \$it) }}">
                            Оформить
                        </a>
                    @else
                        <a class="underline text-sm" href="{{ route('login') }}">Войти, чтобы оформить</a>
                    @endauth
                </div>
            </div>
        @endforeach
    </div>
</x-exam-layout>
BLADE;
    }

    private function orderFormBlade(array $spec, array $orderFields, bool $hasCatalog): string
    {
        // Build inputs from order fields (except user_id and catalog FK)
        $payments = "{{ implode(', ', config('exam.payments', [])) }}";

        $inputs = [];
        foreach ($orderFields as $f) {
            $name = $f['name'];
            $type = $f['type'];

            if ($name === 'user_id')
                continue;
            if ($type === 'foreignId') {
                // skip FK inputs (catalog/status) by default; you can add selects manually if needed
                continue;
            }

            $label = Str::headline($name);
            $old = "{{ old('{$name}') }}";

            if ($name === 'payment') {
                $inputs[] = <<<BLADE
<div>
    <label class="block text-sm mb-1">Способ оплаты</label>
    <select name="payment" class="w-full border rounded p-2">
        @foreach(config('exam.payments', []) as \$p)
            <option value="{{ \$p }}" @selected(old('payment') == \$p)>{{ \$p }}</option>
        @endforeach
    </select>
    @error('payment') <div class="text-red-600 text-sm">{{ \$message }}</div> @enderror
    <div class="text-xs text-gray-500 mt-1">Варианты: {$payments}</div>
</div>
BLADE;
                continue;
            }

            if ($type === 'date') {
                $inputs[] = <<<BLADE
<div>
    <label class="block text-sm mb-1">{$label}</label>
    <input name="{$name}" type="date" value="{$old}" class="w-full border rounded p-2">
    @error('{$name}') <div class="text-red-600 text-sm">{{ \$message }}</div> @enderror
</div>
BLADE;
                continue;
            }

            if ($type === 'time') {
                $inputs[] = <<<BLADE
<div>
    <label class="block text-sm mb-1">{$label}</label>
    <input name="{$name}" type="time" value="{$old}" class="w-full border rounded p-2">
    @error('{$name}') <div class="text-red-600 text-sm">{{ \$message }}</div> @enderror
</div>
BLADE;
                continue;
            }

            if ($type === 'integer') {
                $min = ($name === 'count') ? ' min="1"' : '';
                $def = ($name === 'count') ? "{{ old('count', 1) }}" : $old;
                $inputs[] = <<<BLADE
<div>
    <label class="block text-sm mb-1">{$label}</label>
    <input name="{$name}" type="number"{$min} value="{$def}" class="w-full border rounded p-2">
    @error('{$name}') <div class="text-red-600 text-sm">{{ \$message }}</div> @enderror
</div>
BLADE;
                continue;
            }

            // default string
            $inputs[] = <<<BLADE
<div>
    <label class="block text-sm mb-1">{$label}</label>
    <input name="{$name}" type="text" value="{$old}" class="w-full border rounded p-2">
    @error('{$name}') <div class="text-red-600 text-sm">{{ \$message }}</div> @enderror
</div>
BLADE;
        }

        $inputsHtml = implode("\n\n", $inputs);

        $action = $hasCatalog
            ? "{{ route('exam.order.store', \$item) }}"
            : "{{ route('exam.order.store.noitem') }}";

        $itemBlock = $hasCatalog ? <<<BLADE
<div class="p-3 border rounded bg-gray-50">
    <div class="text-sm text-gray-600">Вы выбрали:</div>
    <div class="font-semibold">{{ \$item->title ?? ('#' . \$item->id) }}</div>
</div>
BLADE : "";

        return <<<BLADE
<x-exam-layout>
    <h1 class="text-xl font-semibold mb-3">Подача заявки</h1>

    {$itemBlock}

    <form method="POST" action="{$action}" class="bg-white border rounded p-4 space-y-3">
        @csrf

        {$inputsHtml}

        <button class="px-4 py-2 rounded bg-black text-white">Отправить</button>
    </form>
</x-exam-layout>
BLADE;
    }

    private function dashboardBlade(bool $hasCatalog, ?string $priceField): string
    {
        $totalCol = ($hasCatalog && $priceField) ? "<th class=\"py-2\">Сумма</th>" : "";
        $totalTd = ($hasCatalog && $priceField) ? "<td class=\"py-2\">{{ (int)(optional(\$o->" . "catalog" . ")->{$priceField} ?? 0) * (int)(\$o->count ?? 0) }}</td>" : "";

        // NOTE: We don't know relation method name for catalog (could be furniture(), tour(), etc.)
        // So we show only ID and count. You can enhance later.
        return <<<BLADE
<x-exam-layout>
    <h1 class="text-xl font-semibold mb-3">Мои заявки</h1>

    <div class="bg-white border rounded p-3">
        @if(\$orders->isEmpty())
            <p>Заявок пока нет.</p>
        @else
            <table class="w-full text-sm">
                <thead>
                <tr class="text-left border-b">
                    <th class="py-2">ID</th>
                    <th class="py-2">Кол-во</th>
                    <th class="py-2">Создано</th>
                </tr>
                </thead>
                <tbody>
                @foreach(\$orders as \$o)
                    <tr class="border-b">
                        <td class="py-2">{{ \$o->id }}</td>
                        <td class="py-2">{{ \$o->count ?? '-' }}</td>
                        <td class="py-2">{{ \$o->created_at?->format('d.m.Y H:i') }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
</x-exam-layout>
BLADE;
    }

    private function adminBlade(bool $hasCatalog, ?string $priceField): string
    {
        return <<<BLADE
<x-exam-layout>
    <h1 class="text-xl font-semibold mb-3">Админ-панель</h1>

    <div class="bg-white border rounded p-3">
        @if(\$orders->isEmpty())
            <p>Заявок нет.</p>
        @else
            <table class="w-full text-sm">
                <thead>
                <tr class="text-left border-b">
                    <th class="py-2">ID</th>
                    <th class="py-2">User ID</th>
                    <th class="py-2">Кол-во</th>
                    <th class="py-2">Создано</th>
                </tr>
                </thead>
                <tbody>
                @foreach(\$orders as \$o)
                    <tr class="border-b">
                        <td class="py-2">{{ \$o->id }}</td>
                        <td class="py-2">{{ \$o->user_id }}</td>
                        <td class="py-2">{{ \$o->count ?? '-' }}</td>
                        <td class="py-2">{{ \$o->created_at?->format('d.m.Y H:i') }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
</x-exam-layout>
BLADE;
    }

    // -------------------- ROUTES PATCH --------------------

    private function patchRoutes(array $spec): void
    {
        $routesPath = base_path('routes/web.php');
        $content = $this->fs->get($routesPath);

        $start = '// EXAM-GEN START';
        $end = '// EXAM-GEN END';

        if (!Str::contains($content, $start) || !Str::contains($content, $end)) {
            $this->error("routes/web.php must contain EXAM-GEN START/END markers.");
            exit(self::FAILURE);
        }

        $prefix = trim((string) ($spec['app']['route_prefix'] ?? ''), '/');
        $p = $prefix ? "/{$prefix}" : "";

        $hasCatalog = !empty($spec['entities']['catalog']);
        $catalogModel = $hasCatalog ? $spec['entities']['catalog']['name'] : null;

        $blockLines = [];
        $blockLines[] = "use App\\Http\\Controllers\\Exam\\OrderController as ExamOrderController;";
        $blockLines[] = "use App\\Http\\Controllers\\Exam\\AdminController as ExamAdminController;";
        if ($hasCatalog) {
            $blockLines[] = "use App\\Models\\{$catalogModel};";
        }
        $blockLines[] = "";
        $blockLines[] = "Route::get('{$p}/', function () {";
        $blockLines[] = "    return view('exam.home');";
        $blockLines[] = "})->name('exam.home');";
        $blockLines[] = "";
        $blockLines[] = "Route::middleware(['auth'])->group(function () {";
        $blockLines[] = "    Route::get('{$p}/dashboard', [ExamOrderController::class, 'dashboard'])->name('exam.dashboard');";

        if ($hasCatalog) {
            // implicit route-model binding: /create/{item}
            $blockLines[] = "    Route::get('{$p}/order/create/{item}', [ExamOrderController::class, 'create'])->name('exam.order.create');";
            $blockLines[] = "    Route::post('{$p}/order/{item}', [ExamOrderController::class, 'store'])->name('exam.order.store');";
        } else {
            $blockLines[] = "    Route::get('{$p}/order/create', [ExamOrderController::class, 'create'])->name('exam.order.create.noitem');";
            $blockLines[] = "    Route::post('{$p}/order', [ExamOrderController::class, 'store'])->name('exam.order.store.noitem');";
        }

        $blockLines[] = "});";
        $blockLines[] = "";
        $blockLines[] = "Route::middleware(['auth', 'admin'])->group(function () {";
        $blockLines[] = "    Route::get('{$p}/admin', [ExamAdminController::class, 'index'])->name('exam.admin');";
        $blockLines[] = "});";

        // NOTE: If you want route-model binding name "item" to map to catalog model,
        // you can add Route::model('item', Catalog::class); inside this block later.
        // But Laravel can resolve by type-hint in controller; here we rely on that.

        $block = $start . "\n" .
            "// (this block is managed by exam:apply, do not edit manually)\n" .
            implode("\n", $blockLines) . "\n" .
            $end;

        $content = $this->replaceBetweenMarkers($content, $start, $end, $block);
        $this->fs->put($routesPath, $content);

        $this->info("✅ Patched routes/web.php (EXAM-GEN block).");
    }
}
