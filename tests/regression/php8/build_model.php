<?php
/**
 * Helper for PropelGeneratedModelTest (run in its own process: the generated classes are eval()'d and a
 * fatal error must not stop the suite).
 *
 * Generates models with the Lightcast builders and build properties (lcDatabasesConfigHandler) and the
 * common Propel behaviors (and enum columns, foreign key rules and a validator, as plugin schemas have; a MySQL
 * sqlType enum is only generated), creates the tables in SQLite, uses the generated classes (save, find,
 * getters with the default date/time formats, update, delete, behaviors), and prints a JSON object:
 * "errors" are the PHP errors, warnings and deprecations raised while generating or using the models,
 * "failures" are wrong results.
 */

error_reporting(-1);
ini_set('display_errors', '0');

define('DS', DIRECTORY_SEPARATOR);
define('ROOT', dirname(__DIR__, 3));

$errors = [];
$failures = [];
$done = false;

set_error_handler(function ($no, $message, $file, $line) use (&$errors) {
    if (!(error_reporting() & $no)) {
        return true; // silenced with @
    }
    $where = strpos($file, ROOT) === 0 ? substr($file, strlen(ROOT) + 1) : basename($file);
    $errors[] = $message . ' in ' . $where . ':' . $line;
    return true;
});

register_shutdown_function(function () use (&$errors, &$failures, &$done) {
    $last = error_get_last();

    if (!$done && $last) {
        $errors[] = 'fatal: ' . $last['message'] . ' in ' . basename($last['file']) . ':' . $last['line'];
    }

    echo json_encode(['errors' => array_values(array_unique($errors)), 'failures' => $failures]);
});

$libs = ROOT . DS . 'source' . DS . 'libs';
$runtime = ROOT . DS . 'source' . DS . '3rdparty' . DS . 'propel' . DS . 'runtime' . DS . 'lib';
$generator = ROOT . DS . 'source' . DS . '3rdparty' . DS . 'propel' . DS . 'generator' . DS . 'lib';
$phing = ROOT . DS . 'source' . DS . '3rdparty' . DS . 'phing' . DS . 'classes';

set_include_path($generator . PATH_SEPARATOR . $phing . PATH_SEPARATOR . $runtime . PATH_SEPARATOR . get_include_path());

$_lc_class_cache = null;
include ROOT . DS . 'source' . DS . 'assets' . DS . 'misc' . DS . 'autoload' . DS . 'autoload.php';

$files = [];

foreach ((array)$_lc_class_cache as $class => $file) {
    $files[$class] = is_file($libs . DS . $file) ? $libs . DS . $file : $runtime . DS . $file;
}

$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($generator));

foreach ($it as $file) {
    $path = $file->getPathname();

    if (substr($path, -4) === '.php' && strpos($path, DS . 'templates' . DS) === false) {
        $files += [substr($file->getFilename(), 0, -4) => $path];
    }
}

spl_autoload_register(function ($class) use ($files) {
    if (isset($files[$class])) {
        require_once $files[$class];
    }
});

require_once $generator . DS . 'util' . DS . 'PropelQuickBuilder.php';
require_once $runtime . DS . 'Propel.php';
// required explicitly by lcPropel, not in the class map
require_once $libs . DS . 'utils' . DS . 'UtcDateTime.class.php';
require_once $libs . DS . 'database' . DS . 'propel' . DS . 'lcPropelDateTime.class.php';

// the Lightcast builders, with the build properties hosts get from lcDatabasesConfigHandler
class lcTestGeneratorConfig extends QuickGeneratorConfig
{
    public function __construct(?PropelPlatformInterface $platform = null)
    {
        parent::__construct($platform);

        foreach ([
                     'addGenericAccessors' => true,
                     'addGenericMutators' => true,
                     'useDateTimeClass' => true,
                     'addSaveMethod' => true,
                     'addTimeStamp' => true,
                     'basePrefix' => 'Base',
                     'saveException' => 'PropelException',
                     'packageObjectModel' => true,
                     'defaultTimeStampFormat' => 'Y-m-d H:i:s',
                     'defaultTimeFormat' => '%X',
                     'defaultDateFormat' => '%F',
                     'builderAddIncludes' => false,
                     'builderAddComments' => true,
                     'builderAddBehaviors' => true,
                 ] as $name => $value) {
            $this->setBuildProperty($name, $value);
        }

        $this->builders = array_merge($this->builders, [
            'query' => 'lcPropelBaseQueryBuilder',
            'peer' => 'lcPropelBasePeerBuilder',
            'object' => 'lcPropelBaseObjectBuilder',
            'objectstub' => 'lcPropelObjectStubBuilder',
            'peerstub' => 'lcPropelPeerStubBuilder',
            'tablemap' => 'lcPropelTableMapBuilder',
        ]);
    }

    public function getConfiguredBuilder(Table $table, $type)
    {
        $class = $this->builders[$type];
        $builder = new $class($table);
        $builder->setGeneratorConfig($this);

        return $builder;
    }
}

// the application context the generated objects read in their constructor (lcBasePropelObject)
class lcTestModelAppConfiguration extends lcApplicationConfiguration
{
    public $dispatcher;

    public function getApplicationName()
    {
        return 'test';
    }

    public function getConfigParserVars(): array
    {
        return [];
    }

    public function getProjectConfigDir()
    {
    }

    public function getConfigDir()
    {
    }

    public function getEventDispatcher(): ?lcEventDispatcher
    {
        return $this->dispatcher;
    }
}

$GLOBALS['configuration'] = (new ReflectionClass('lcTestModelAppConfiguration'))->newInstanceWithoutConstructor();
$GLOBALS['configuration']->dispatcher = new lcEventDispatcher();
lcApp::getInstance()->setDefaultTimezone(new DateTimeZone('UTC'));

$check = function ($label, $expected, $actual) use (&$failures) {
    if ($expected !== $actual) {
        $failures[] = $label . ': expected ' . var_export($expected, true) . ', got ' . var_export($actual, true);
    }
};

$schema = <<<'XML'
<database name="lc_test" package="models" defaultIdMethod="native" baseClass="lcBasePropelObject" defaultTranslateMethod="$this-&gt;translate">
    <table name="lc_author" phpName="LcAuthor">
        <column name="id" type="INTEGER" primaryKey="true" autoIncrement="true"/>
        <column name="name" type="VARCHAR" size="100" required="true"/>
        <behavior name="timestampable"/>
        <behavior name="sluggable"><parameter name="slug_pattern" value="{Name}"/></behavior>
    </table>
    <table name="lc_book" phpName="LcBook">
        <column name="id" type="INTEGER" primaryKey="true" autoIncrement="true"/>
        <column name="author_id" type="INTEGER"/>
        <column name="title" type="VARCHAR" size="100"/>
        <column name="published_on" type="DATE"/>
        <column name="starts_at" type="TIME"/>
        <column name="price" type="DECIMAL" size="10" scale="2"/>
        <column name="in_stock" type="BOOLEAN" defaultValue="true"/>
        <column name="status" type="ENUM" valueSet="draft, published"/>
        <foreign-key foreignTable="lc_author" onDelete="CASCADE" onUpdate="RESTRICT"><reference local="author_id" foreign="id"/></foreign-key>
        <validator column="title"><rule name="required" message="Required Field"/></validator>
        <behavior name="sortable"/>
        <behavior name="soft_delete"/>
    </table>
    <table name="lc_category" phpName="LcCategory">
        <column name="id" type="INTEGER" primaryKey="true" autoIncrement="true"/>
        <column name="title" type="VARCHAR" size="100"/>
        <behavior name="nested_set"/>
        <behavior name="query_cache"/>
    </table>
</database>
XML;

$builder = new PropelQuickBuilder();
$builder->setConfig(new lcTestGeneratorConfig());
$builder->setSchema($schema);
// 2.0 generates only the base classes (namespace Gen\Propel\Models\Om); the model classes the base classes
// instantiate (OM_ACTUAL_CLASS) live in the package's namespace in the host, written once by hand or by the
// skeleton generator. Declared here like a host has them: Models\LcAuthor extends Om\BaseLcAuthor, etc.
spl_autoload_register(function ($class) {
    $om = 'Gen\\Propel\\Models\\Om\\';
    if (strpos($class, 'Models\\') === 0 && substr_count($class, '\\') === 1) {
        $short = substr($class, 7);
        $base = $om . 'Base' . $short;
        if (class_exists($base)) {
            eval('namespace Models; class ' . $short . ' extends \\' . $base . ' {}');
        }
    } elseif (strpos($class, '\\') === false && class_exists('Models\\' . $class)) {
        class_alias('Models\\' . $class, $class);
    } elseif (strpos($class, '\\') === false && class_exists($om . $class)) {
        class_alias($om . $class, $class);
    }
});
// versionable is left out on 2.0: its version class is instantiated from the abstract Om base
// (a 2.0 generator limitation, not a PHP 8 issue; no 2.0 host uses Propel behaviors)
$builder->build(null, null, null, null, ['tablemap', 'peer', 'object', 'query', 'querystub']);

// a MySQL enum given as sqlType, as plugin schemas have: generated only (SQLite can't create it)
$mysql_schema = <<<'XML'
<database name="lc_test_mysql" package="models" defaultIdMethod="native" baseClass="lcBasePropelObject" defaultTranslateMethod="$this-&gt;translate">
    <table name="lc_flag" phpName="LcFlag">
        <column name="id" type="INTEGER" primaryKey="true" autoIncrement="true"/>
        <column name="is_enabled" type="CHAR" sqlType="enum('yes','no')" required="true" defaultValue="yes"/>
    </table>
</database>
XML;
require_once $generator . DS . 'platform' . DS . 'MysqlPlatform.php';
$mysql_builder = new PropelQuickBuilder();
$mysql_builder->setPlatform(new MysqlPlatform());
$mysql_builder->setConfig(new lcTestGeneratorConfig(new MysqlPlatform()));
$mysql_builder->setSchema($mysql_schema);
$check('sqlType enum: the value set', ['yes', 'no'], $mysql_builder->getDatabase()->getTable('lc_flag')->getColumn('is_enabled')->getValueSet());
$check('sqlType enum: classes generated', true, strpos($mysql_builder->getClasses(), 'class BaseLcFlag ') !== false);

$author = new LcAuthor();
$author->setName('Jane Doe');
$author->save();
$check('timestampable: created_at set', true, $author->getCreatedAt() !== null);
$check('sluggable: slug', 'jane-doe', $author->getSlug());

$book = new LcBook();
$book->setLcAuthor($author);
$book->setTitle('First');
$book->setPublishedOn('2026-01-02');
$book->setStartsAt('09:30:00');
$book->setPrice(12.5);
$book->setStatus('published');
$book->save();

$book2 = new LcBook();
$book2->setTitle('Second');
$book2->save();

LcBookPeer::clearInstancePool();
$found = LcBookQuery::create()->filterByTitle('First')->findOne();
$check('find by column', 'First', $found ? $found->getTitle() : null);
$check('date getter, default format', '2026-01-02', $found->getPublishedOn());
$check('date getter, date() format', '02.01.2026', $found->getPublishedOn('d.m.Y'));
$check('time getter, date() format', '09:30', $found->getStartsAt('H:i'));
$check('enum (valueSet) column', 'published', $found->getStatus());
$check('validator from the schema', true, LcBookPeer::getTableMap()->getColumn('title')->hasValidators());
$check('related object', 'Jane Doe', $found->getLcAuthor()->getName());
$check('toArray()', 'First', $found->toArray()['Title']);
$check('sortable: rank', 1, $found->getRank());
$found->moveDown();
$check('sortable: moved down', 2, $found->getRank());
$found->setTitle('First, edited');
$found->save();
$check('count', 2, LcBookQuery::create()->count());

// null keys: an unsaved object, and a left join that finds nothing (the related primary key is null)
$check('toArray() of an unsaved object', null, (new LcBook())->toArray()['Id']);
$related = new LcBook();
$related->setLcAuthor(new LcAuthor());
$check('toArray() of unsaved related objects', null, $related->toArray(BasePeer::TYPE_PHPNAME, true, [], true)['LcAuthor']['Id']);
LcBookPeer::clearInstancePool();
LcAuthorPeer::clearInstancePool();
$joined = LcBookQuery::create()->leftJoinLcAuthor()->with('LcAuthor')->orderByTitle()->find();
$check('left join: with a related object', 'Jane Doe', $joined[0]->getLcAuthor()->getName());
$check('left join: without a related object', null, $joined[1]->getLcAuthor());
$found->delete();
$check('soft delete: hidden', 1, LcBookQuery::create()->count());

$root = new LcCategory();
$root->setTitle('Root');
$root->makeRoot();
$root->save();
$child = new LcCategory();
$child->setTitle('Child');
$child->insertAsLastChildOf($root);
$child->save();
$check('nested set: children', 1, count($root->getChildren()));
$child->setTitle('Child, edited');
$child->save();

$done = true;
