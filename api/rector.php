<?php

declare(strict_types=1);

use Rector\CodeQuality\Rector\BooleanOr\RepeatedOrEqualToInArrayRector;
use Rector\CodeQuality\Rector\Empty_\SimplifyEmptyCheckOnEmptyArrayRector;
use Rector\CodeQuality\Rector\FuncCall\SingleInArrayToCompareRector;
use Rector\CodeQuality\Rector\FunctionLike\SimplifyUselessVariableRector;
use Rector\CodeQuality\Rector\Ternary\ArrayKeyExistsTernaryThenValueToCoalescingRector;
use Rector\CodingStyle\Rector\FuncCall\FunctionFirstClassCallableRector;
use Rector\CodingStyle\Rector\Stmt\RemoveUselessAliasInUseStatementRector;
use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\Assign\RemoveDoubleSelfAssignRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUnusedPrivateMethodParameterRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUnusedPromotedPropertyRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUselessParamTagRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUselessReturnTagRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveVoidDocblockFromMagicMethodRector;
use Rector\DeadCode\Rector\Property\RemoveUselessVarTagRector;
use Rector\EarlyReturn\Rector\If_\RemoveAlwaysElseRector;
use Rector\Php55\Rector\String_\StringClassNameToClassConstantRector;
use Rector\Php56\Rector\FuncCall\PowToExpRector;
use Rector\Php70\Rector\FuncCall\RandomFunctionRector;
use Rector\Php70\Rector\StmtsAwareInterface\IfIssetToCoalescingRector;
use Rector\Php70\Rector\Ternary\TernaryToNullCoalescingRector;
use Rector\Php74\Rector\Assign\NullCoalescingOperatorRector;
use Rector\Php74\Rector\If_\IfToNullCoalescingAssignRector;
use Rector\Php80\Rector\Catch_\RemoveUnusedVariableInCatchRector;
use Rector\Php80\Rector\Class_\ClassPropertyAssignToConstructorPromotionRector;
use Rector\Php80\Rector\FuncCall\ClassOnObjectRector;
use Rector\Php80\Rector\Identical\StrStartsWithRector;
use Rector\Php80\Rector\NotIdentical\StrContainsRector;
use Rector\Php81\Rector\Array_\ArrayToFirstClassCallableRector;
use Rector\Php81\Rector\MethodCall\RemoveReflectionSetAccessibleCallsRector;
use Rector\Php81\Rector\Property\ReadOnlyPropertyRector;
use Rector\Php82\Rector\Class_\ReadOnlyClassRector;
use Rector\Php82\Rector\Encapsed\VariableInStringInterpolationFixerRector;
use Rector\Php83\Rector\ClassConst\AddTypeToConstRector;
use Rector\TypeDeclaration\Rector\ArrowFunction\AddArrowFunctionReturnTypeRector;
use Rector\TypeDeclaration\Rector\Class_\AddTestsVoidReturnTypeWhereNoReturnRector;
use Rector\TypeDeclaration\Rector\Class_\PropertyTypeFromStrictSetterGetterRector;
use Rector\TypeDeclaration\Rector\ClassLike\AddVoidReturnTypeWhereNoReturnRector;
use Rector\TypeDeclaration\Rector\ClassMethod\AddMethodCallBasedStrictParamTypeRector;
use Rector\TypeDeclaration\Rector\ClassMethod\AddReturnTypeFromTryCatchTypeRector;
use Rector\TypeDeclaration\Rector\ClassMethod\BoolReturnTypeFromBooleanConstAndStrictReturnsRector;
use Rector\TypeDeclaration\Rector\ClassMethod\BoolReturnTypeFromBooleanConstReturnsRector;
use Rector\TypeDeclaration\Rector\ClassMethod\BoolReturnTypeFromBooleanStrictReturnsRector;
use Rector\TypeDeclaration\Rector\ClassMethod\PrivateMethodReturnTypeFromStrictNewArrayRector;
use Rector\TypeDeclaration\Rector\ClassMethod\ReturnTypeFromReturnDirectArrayRector;
use Rector\TypeDeclaration\Rector\ClassMethod\ReturnTypeFromStrictFluentReturnRector;
use Rector\TypeDeclaration\Rector\ClassMethod\ReturnTypeFromStrictNativeCallRector;
use Rector\TypeDeclaration\Rector\ClassMethod\ReturnTypeFromStrictNewArrayRector;
use Rector\TypeDeclaration\Rector\ClassMethod\ReturnTypeFromStrictTypedPropertyRector;
use Rector\TypeDeclaration\Rector\ClassMethod\StringReturnTypeFromStrictStringReturnsRector;
use Rector\TypeDeclaration\Rector\Closure\AddClosureNeverReturnTypeRector;
use Rector\TypeDeclaration\Rector\Closure\AddClosureVoidReturnTypeWhereNoReturnRector;
use Rector\TypeDeclaration\Rector\Closure\ClosureReturnTypeFromAssertInstanceOfRector;
use Rector\TypeDeclaration\Rector\Closure\ClosureReturnTypeRector;
use Rector\TypeDeclaration\Rector\FuncCall\AddArrayAnyAllClosureParamTypeRector;
use Rector\TypeDeclaration\Rector\FuncCall\AddArrayFunctionClosureParamTypeRector;
use Rector\TypeDeclaration\Rector\FunctionLike\AddClosureParamTypeForArrayMapRector;
use Rector\TypeDeclaration\Rector\FunctionLike\AddClosureParamTypeForArrayReduceRector;
use Rector\TypeDeclaration\Rector\Property\TypedPropertyFromAssignsRector;

return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/app',
        __DIR__ . '/database',
        __DIR__ . '/routes',
        __DIR__ . '/tests',
    ])
    ->withSkip([
        // bundled third-party library
        __DIR__ . '/app/Service/Forms/Analytics/BrowserDetection.php',
        // mocked in tests, Mockery cannot extend a readonly class
        ReadOnlyClassRector::class => [
            __DIR__ . '/app/Enterprise/Oidc/ProvisioningService.php',
            __DIR__ . '/app/Service/Forms/FormExportService.php',
            __DIR__ . '/app/Service/Forms/FormSummaryService.php',
        ],
        // keep the early return for the preloaded count
        IfIssetToCoalescingRector::class => [
            __DIR__ . '/app/Models/Forms/Form.php',
        ],
        // keep null, '' and [] checks spelled out
        RepeatedOrEqualToInArrayRector::class => [
            __DIR__ . '/app/Service/FormImport/Importers/FilloutImporter.php',
            __DIR__ . '/app/Service/FormImport/Importers/TallyImporter.php',
            __DIR__ . '/app/Service/Formulas/Functions/LogicFunctions.php',
            __DIR__ . '/app/Service/Forms/FormSummaryService.php',
        ],
        // keep listeners resolved by the container
        ArrayToFirstClassCallableRector::class => [
            __DIR__ . '/app/Service/Telemetry/TelemetrySubscriber.php',
        ],
        // keep explicit @return mixed
        RemoveUselessReturnTagRector::class => [
            __DIR__ . '/app/Models/Traits/CachableAttributes.php',
        ],
    ])
    ->withRules([
        RepeatedOrEqualToInArrayRector::class,
        SimplifyEmptyCheckOnEmptyArrayRector::class,
        SingleInArrayToCompareRector::class,
        SimplifyUselessVariableRector::class,
        ArrayKeyExistsTernaryThenValueToCoalescingRector::class,
        FunctionFirstClassCallableRector::class,
        RemoveUselessAliasInUseStatementRector::class,
        RemoveDoubleSelfAssignRector::class,
        RemoveUnusedPrivateMethodParameterRector::class,
        RemoveUnusedPromotedPropertyRector::class,
        RemoveUselessParamTagRector::class,
        RemoveUselessReturnTagRector::class,
        RemoveVoidDocblockFromMagicMethodRector::class,
        RemoveUselessVarTagRector::class,
        RemoveAlwaysElseRector::class,
        StringClassNameToClassConstantRector::class,
        PowToExpRector::class,
        RandomFunctionRector::class,
        IfIssetToCoalescingRector::class,
        TernaryToNullCoalescingRector::class,
        NullCoalescingOperatorRector::class,
        IfToNullCoalescingAssignRector::class,
        RemoveUnusedVariableInCatchRector::class,
        ClassPropertyAssignToConstructorPromotionRector::class,
        ClassOnObjectRector::class,
        StrStartsWithRector::class,
        StrContainsRector::class,
        ArrayToFirstClassCallableRector::class,
        RemoveReflectionSetAccessibleCallsRector::class,
        ReadOnlyPropertyRector::class,
        ReadOnlyClassRector::class,
        VariableInStringInterpolationFixerRector::class,
        AddTypeToConstRector::class,
        AddArrowFunctionReturnTypeRector::class,
        AddVoidReturnTypeWhereNoReturnRector::class,
        AddMethodCallBasedStrictParamTypeRector::class,
        AddReturnTypeFromTryCatchTypeRector::class,
        BoolReturnTypeFromBooleanConstAndStrictReturnsRector::class,
        BoolReturnTypeFromBooleanConstReturnsRector::class,
        BoolReturnTypeFromBooleanStrictReturnsRector::class,
        PrivateMethodReturnTypeFromStrictNewArrayRector::class,
        ReturnTypeFromReturnDirectArrayRector::class,
        ReturnTypeFromStrictFluentReturnRector::class,
        ReturnTypeFromStrictNativeCallRector::class,
        ReturnTypeFromStrictNewArrayRector::class,
        ReturnTypeFromStrictTypedPropertyRector::class,
        StringReturnTypeFromStrictStringReturnsRector::class,
        AddTestsVoidReturnTypeWhereNoReturnRector::class,
        PropertyTypeFromStrictSetterGetterRector::class,
        AddClosureNeverReturnTypeRector::class,
        AddClosureVoidReturnTypeWhereNoReturnRector::class,
        ClosureReturnTypeFromAssertInstanceOfRector::class,
        ClosureReturnTypeRector::class,
        AddArrayAnyAllClosureParamTypeRector::class,
        AddArrayFunctionClosureParamTypeRector::class,
        AddClosureParamTypeForArrayMapRector::class,
        AddClosureParamTypeForArrayReduceRector::class,
        TypedPropertyFromAssignsRector::class,
    ]);
