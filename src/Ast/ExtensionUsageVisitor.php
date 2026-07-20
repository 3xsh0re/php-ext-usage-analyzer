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

        if ($node instanceof Expr\MethodCall) {
            $this->handleMethodCall($node);
        }

        return null;
    }

    public function leaveNode(Node $node)
    {
        if ($this->startsTypeScope($node)) {
            $this->typeStack->pop();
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
            return;
        }

        $environment->setVariableType($node->var->name, $inferredType);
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
        );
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