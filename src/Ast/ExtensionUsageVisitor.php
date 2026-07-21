<?php

declare(strict_types=1);

namespace ExtScan\Ast;

use ExtScan\Model\CallSite;
use ExtScan\Model\UnresolvedCall;
use ExtScan\Symbol\ExtensionIndex;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar;
use PhpParser\Node\Stmt;
use PhpParser\NodeVisitorAbstract;

final class ExtensionUsageVisitor extends NodeVisitorAbstract
{
    /**
     * @var list<CallSite>
     */
    private array $callSites = [];

    /**
     * @var list<UnresolvedCall>
     */
    private array $unresolvedCalls = [];

    private TypeEnvironmentStack $typeStack;

    /**
     * @var list<string>
     */
    private array $classStack = [];

    /**
     * @var list<array<string, list<string>>>
     */
    private array $literalStringScopes = [];

    private int $branchDepth = 0;

    public function __construct(
        private readonly ExtensionIndex $extensionIndex,
        private readonly ProjectDefinitionIndex $projectDefinitions,
        private readonly string $file,
        private readonly string $scope,
        private readonly ?PropertyTypeIndex $propertyTypeIndex = null,
    ) {
        $this->typeStack = new TypeEnvironmentStack();
    }

    public function beforeTraverse(array $nodes)
    {
        $this->typeStack->push(new TypeEnvironment());
        $this->literalStringScopes[] = [];

        return null;
    }

    public function enterNode(Node $node)
    {
        if ($this->startsBranchScope($node)) {
            $this->branchDepth++;
        }

        if ($this->startsClassScope($node)) {
            $className = $node->namespacedName?->toString();
            if ($className !== null) {
                $this->classStack[] = $className;
            }
        }

        if ($this->startsTypeScope($node)) {
            $environment = new TypeEnvironment();
            $this->seedParameterTypes($environment, $node);
            $this->typeStack->push($environment);
            $this->literalStringScopes[] = [];
        }

        if ($node instanceof Stmt\Foreach_) {
            $this->handleForeach($node);
            return null;
        }

        if ($node instanceof Expr\Assign) {
            $this->handleAssignment($node);
            return null;
        }

        if ($node instanceof Expr\FuncCall) {
            $this->handleFunctionCall($node);
            return null;
        }

        if ($node instanceof Expr\New_) {
            $this->handleNewExpression($node);
            return null;
        }

        if ($node instanceof Expr\StaticCall) {
            $this->handleStaticCall($node);
            return null;
        }

        if ($node instanceof Expr\ClassConstFetch) {
            $this->handleClassConstFetch($node);
            return null;
        }

        if ($node instanceof Expr\MethodCall) {
            $this->handleMethodCall($node);
        }

        if ($node instanceof Scalar\String_) {
            $this->handleStringLiteral($node);
        }

        return null;
    }

    public function leaveNode(Node $node)
    {
        if ($this->startsTypeScope($node)) {
            $this->typeStack->pop();
            array_pop($this->literalStringScopes);
        }

        if ($this->startsClassScope($node) && $this->classStack !== []) {
            array_pop($this->classStack);
        }

        if ($this->startsBranchScope($node) && $this->branchDepth > 0) {
            $this->branchDepth--;
        }

        return null;
    }

    public function afterTraverse(array $nodes)
    {
        $this->typeStack->pop();
        array_pop($this->literalStringScopes);

        return null;
    }

    /**
     * @return list<CallSite>
     */
    public function getCallSites(): array
    {
        return $this->callSites;
    }

    /**
     * @return list<UnresolvedCall>
     */
    public function getUnresolvedCalls(): array
    {
        return $this->unresolvedCalls;
    }

    private function handleForeach(Stmt\Foreach_ $node): void
    {
        if (!$node->valueVar instanceof Expr\Variable || !is_string($node->valueVar->name)) {
            return;
        }

        $values = $this->inferLiteralStrings($node->expr);
        if ($values === null) {
            $this->removeLiteralStrings($node->valueVar->name);
            return;
        }

        $this->setLiteralStrings($node->valueVar->name, $values);
    }

    private function handleAssignment(Expr\Assign $node): void
    {
        $environment = $this->typeStack->current();
        if ($environment === null || $this->branchDepth > 0) {
            return;
        }

        if (!$node->var instanceof Expr\Variable || !is_string($node->var->name)) {
            return;
        }

        $inferredType = $this->inferClassFromExpression($node->expr);
        if ($inferredType === null) {
            $environment->removeVariableType($node->var->name);
        } else {
            $environment->setVariableType($node->var->name, $inferredType);
        }

        $literalValues = $this->inferLiteralStrings($node->expr);
        if ($literalValues === null) {
            $this->removeLiteralStrings($node->var->name);
            return;
        }

        $this->setLiteralStrings($node->var->name, $literalValues);
    }

    private function handleFunctionCall(Expr\FuncCall $node): void
    {
        if (!$node->name instanceof Name) {
            $this->recordUnresolved($node, 'dynamic_function', $this->describeNode($node->name));
            return;
        }

        if ($node->name->isQualified() && !$node->name instanceof FullyQualified) {
            return;
        }

        if (!$node->name instanceof FullyQualified) {
            $namespacedName = $node->name->getAttribute('namespacedName');
            if ($namespacedName instanceof Name && $this->projectDefinitions->hasFunction($namespacedName->toString())) {
                return;
            }
        }

        $symbol = ExtensionIndex::normalizeName($node->name->toString());

        if ($symbol === 'extension_loaded') {
            $this->handleExtensionLoadedCall($node);
            return;
        }

        if ($this->extensionIndex->isAmbiguousFunction($symbol)) {
            $this->recordUnresolved($node, 'ambiguous_symbol', $symbol);
            return;
        }

        $extension = $this->extensionIndex->extensionForFunction($symbol);
        if ($extension === null) {
            return;
        }

        $this->callSites[] = new CallSite(
            extension: $extension,
            symbol: $symbol,
            file: $this->file,
            line: $node->getStartLine(),
            filePosition: max(0, $node->getStartFilePos()),
            nodeType: 'FuncCall',
            scope: $this->scope,
            confidence: 'exact',
            evidenceSource: 'function_call',
        );
    }

    private function handleExtensionLoadedCall(Expr\FuncCall $node): void
    {
        if (!isset($node->args[0])) {
            return;
        }

        $extensions = $this->inferLiteralStrings($node->args[0]->value);
        if ($extensions === null) {
            return;
        }

        foreach ($extensions as $extensionName) {
            $normalizedExtension = strtolower($extensionName);
            if ($normalizedExtension === '') {
                continue;
            }

            $this->callSites[] = new CallSite(
                extension: $normalizedExtension,
                symbol: 'extension_loaded(' . $normalizedExtension . ')',
                file: $this->file,
                line: $node->getStartLine(),
                filePosition: max(0, $node->getStartFilePos()),
                nodeType: 'FuncCall',
                scope: $this->scope,
                confidence: 'exact',
                evidenceSource: 'extension_check',
            );
        }
    }

    private function handleNewExpression(Expr\New_ $node): void
    {
        if (!$node->class instanceof Name) {
            $this->recordUnresolved($node, 'dynamic_class', $this->describeNode($node->class));
            return;
        }

        $className = ltrim($node->class->toString(), '\\');
        if ($this->projectDefinitions->hasClassLike($className)) {
            return;
        }

        if ($this->extensionIndex->isAmbiguousClass($className)) {
            $this->recordUnresolved($node, 'ambiguous_symbol', $className);
            return;
        }

        $extension = $this->extensionIndex->extensionForClass($className);
        if ($extension === null) {
            return;
        }

        $this->callSites[] = new CallSite(
            extension: $extension,
            symbol: 'new ' . $className,
            file: $this->file,
            line: $node->getStartLine(),
            filePosition: max(0, $node->getStartFilePos()),
            nodeType: 'New',
            scope: $this->scope,
            confidence: 'exact',
            evidenceSource: 'object_instantiation',
        );
    }

    private function handleStaticCall(Expr\StaticCall $node): void
    {
        if (!$node->class instanceof Name) {
            $this->recordUnresolved($node, 'dynamic_class', $this->describeNode($node->class));
            return;
        }

        if (!$node->name instanceof Identifier) {
            $this->recordUnresolved($node, 'dynamic_static_method', $this->describeNode($node->name));
            return;
        }

        $className = ltrim($node->class->toString(), '\\');
        if ($this->projectDefinitions->hasClassLike($className)) {
            return;
        }

        if ($this->extensionIndex->isAmbiguousClass($className)) {
            $this->recordUnresolved($node, 'ambiguous_symbol', $className . '::' . $node->name->toString());
            return;
        }

        $extension = $this->extensionIndex->extensionForClass($className);
        if ($extension === null) {
            return;
        }

        if (!$this->extensionIndex->hasMethod($className, $node->name->toString())) {
            return;
        }

        $this->callSites[] = new CallSite(
            extension: $extension,
            symbol: $className . '::' . ExtensionIndex::normalizeName($node->name->toString()),
            file: $this->file,
            line: $node->getStartLine(),
            filePosition: max(0, $node->getStartFilePos()),
            nodeType: 'StaticCall',
            scope: $this->scope,
            confidence: 'exact',
            evidenceSource: 'static_call',
        );
    }

    private function handleClassConstFetch(Expr\ClassConstFetch $node): void
    {
        if (!$node->class instanceof Name) {
            $this->recordUnresolved($node, 'dynamic_class', $this->describeNode($node->class));
            return;
        }

        if (!$node->name instanceof Identifier) {
            return;
        }

        $className = ltrim($node->class->toString(), '\\');
        if ($this->projectDefinitions->hasClassLike($className)) {
            return;
        }

        if ($this->extensionIndex->isAmbiguousClass($className)) {
            $this->recordUnresolved($node, 'ambiguous_symbol', $className . '::' . $node->name->toString());
            return;
        }

        $extension = $this->extensionIndex->extensionForClass($className);
        if ($extension === null) {
            return;
        }

        $this->callSites[] = new CallSite(
            extension: $extension,
            symbol: $className . '::' . $node->name->toString(),
            file: $this->file,
            line: $node->getStartLine(),
            filePosition: max(0, $node->getStartFilePos()),
            nodeType: 'ClassConstFetch',
            scope: $this->scope,
            confidence: 'exact',
            evidenceSource: 'class_constant',
        );
    }

    private function handleMethodCall(Expr\MethodCall $node): void
    {
        if (!$node->name instanceof Identifier) {
            $this->recordUnresolved($node, 'dynamic_method', $this->describeNode($node->name));
            return;
        }

        $receiverClass = $this->inferReceiverClass($node->var);
        if ($receiverClass === null) {
            $this->recordUnresolved($node, 'unknown_receiver_type', $this->describeNode($node->var) . '->' . $node->name->toString());
            return;
        }

        $extension = $this->extensionIndex->extensionForClass($receiverClass);
        if ($extension === null) {
            return;
        }

        if (!$this->extensionIndex->hasMethod($receiverClass, $node->name->toString())) {
            return;
        }

        $this->callSites[] = new CallSite(
            extension: $extension,
            symbol: $receiverClass . '::' . ExtensionIndex::normalizeName($node->name->toString()),
            file: $this->file,
            line: $node->getStartLine(),
            filePosition: max(0, $node->getStartFilePos()),
            nodeType: 'MethodCall',
            scope: $this->scope,
            confidence: 'local-inferred',
            evidenceSource: 'inferred_method_call',
        );
    }

    private function handleStringLiteral(Scalar\String_ $node): void
    {
        if (stripos($node->value, 'phar://') !== 0) {
            return;
        }

        $this->callSites[] = new CallSite(
            extension: 'phar',
            symbol: 'phar://',
            file: $this->file,
            line: $node->getStartLine(),
            filePosition: max(0, $node->getStartFilePos()),
            nodeType: 'StringLiteral',
            scope: $this->scope,
            confidence: 'exact',
            evidenceSource: 'stream_wrapper',
        );
    }

    private function inferReceiverClass(Node $receiver): ?string
    {
        if ($receiver instanceof Expr\Variable && is_string($receiver->name)) {
            return $this->typeStack->current()?->getVariableType($receiver->name);
        }

        if (
            $receiver instanceof Expr\PropertyFetch
            && $receiver->var instanceof Expr\Variable
            && $receiver->var->name === 'this'
            && $receiver->name instanceof Identifier
        ) {
            $currentClass = $this->currentClassName();
            if ($currentClass === null || $this->propertyTypeIndex === null) {
                return null;
            }

            return $this->propertyTypeIndex->getPropertyType($currentClass, $receiver->name->toString());
        }

        return null;
    }

    private function inferClassFromExpression(Node $expression): ?string
    {
        if ($expression instanceof Expr\New_ && $expression->class instanceof Name) {
            $className = ltrim($expression->class->toString(), '\\');
            if ($this->projectDefinitions->hasClassLike($className)) {
                return null;
            }

            return $className;
        }

        if ($expression instanceof Expr\Variable && is_string($expression->name)) {
            return $this->typeStack->current()?->getVariableType($expression->name);
        }

        return null;
    }

    /**
     * @return list<string>|null
     */
    private function inferLiteralStrings(Node $expression): ?array
    {
        if ($expression instanceof Scalar\String_) {
            return [$expression->value];
        }

        if ($expression instanceof Expr\Variable && is_string($expression->name)) {
            return $this->getLiteralStrings($expression->name);
        }

        if ($expression instanceof Expr\Array_) {
            $values = [];
            foreach ($expression->items as $item) {
                if ($item === null) {
                    continue;
                }

                $itemValues = $this->inferLiteralStrings($item->value);
                if ($itemValues === null) {
                    continue;
                }

                foreach ($itemValues as $itemValue) {
                    $values[$itemValue] = true;
                }
            }

            if ($values === []) {
                return null;
            }

            return array_keys($values);
        }

        return null;
    }

    private function seedParameterTypes(TypeEnvironment $environment, Node $node): void
    {
        if (!$node instanceof Stmt\Function_ && !$node instanceof Stmt\ClassMethod && !$node instanceof Expr\Closure && !$node instanceof Expr\ArrowFunction) {
            return;
        }

        foreach ($node->params as $param) {
            if (!$param->var instanceof Expr\Variable || !is_string($param->var->name)) {
                continue;
            }

            $typeName = $this->extractNamedClassType($param->type);
            if ($typeName === null) {
                continue;
            }

            $environment->setVariableType($param->var->name, $typeName);
        }
    }

    private function extractNamedClassType(Node|null $type): ?string
    {
        if ($type instanceof Name) {
            return ltrim($type->toString(), '\\');
        }

        if ($type instanceof Node\NullableType && $type->type instanceof Name) {
            return ltrim($type->type->toString(), '\\');
        }

        return null;
    }

    private function currentClassName(): ?string
    {
        if ($this->classStack === []) {
            return null;
        }

        return $this->classStack[array_key_last($this->classStack)];
    }

    private function startsTypeScope(Node $node): bool
    {
        return $node instanceof Stmt\Function_
            || $node instanceof Stmt\ClassMethod
            || $node instanceof Expr\Closure
            || $node instanceof Expr\ArrowFunction;
    }

    private function startsClassScope(Node $node): bool
    {
        return $node instanceof Stmt\Class_;
    }

    private function startsBranchScope(Node $node): bool
    {
        return $node instanceof Stmt\If_
            || $node instanceof Stmt\ElseIf_
            || $node instanceof Stmt\Else_
            || $node instanceof Stmt\For_
            || $node instanceof Stmt\Foreach_
            || $node instanceof Stmt\While_
            || $node instanceof Stmt\Do_
            || $node instanceof Stmt\Switch_
            || $node instanceof Stmt\Case_
            || $node instanceof Stmt\TryCatch
            || $node instanceof Stmt\Catch_
            || $node instanceof Stmt\Finally_;
    }

    private function recordUnresolved(Node $node, string $reason, string $expression): void
    {
        $this->unresolvedCalls[] = new UnresolvedCall(
            file: $this->file,
            line: $node->getStartLine(),
            nodeType: $node->getType(),
            scope: $this->scope,
            reason: $reason,
            expression: $expression,
        );
    }

    private function setLiteralStrings(string $variableName, array $values): void
    {
        if ($this->literalStringScopes === []) {
            return;
        }

        $normalized = [];
        foreach ($values as $value) {
            $normalized[$value] = true;
        }

        $this->literalStringScopes[array_key_last($this->literalStringScopes)][$variableName] = array_keys($normalized);
    }

    /**
     * @return list<string>|null
     */
    private function getLiteralStrings(string $variableName): ?array
    {
        for ($index = array_key_last($this->literalStringScopes); $index !== null && $index >= 0; $index--) {
            if (isset($this->literalStringScopes[$index][$variableName])) {
                return $this->literalStringScopes[$index][$variableName];
            }
        }

        return null;
    }

    private function removeLiteralStrings(string $variableName): void
    {
        if ($this->literalStringScopes === []) {
            return;
        }

        unset($this->literalStringScopes[array_key_last($this->literalStringScopes)][$variableName]);
    }

    private function describeNode(Node|string|null $value): string
    {
        if ($value instanceof Identifier || $value instanceof Name) {
            return $value->toString();
        }

        if ($value instanceof Expr\Variable) {
            if (is_string($value->name)) {
                return '$' . $value->name;
            }

            return '$<dynamic>';
        }

        if ($value instanceof Expr\PropertyFetch) {
            if ($value->var instanceof Expr\Variable && $value->name instanceof Identifier && is_string($value->var->name)) {
                return '$' . $value->var->name . '->' . $value->name->toString();
            }

            return '<property-fetch>';
        }

        if (is_string($value)) {
            return $value;
        }

        return '<dynamic>';
    }
}
