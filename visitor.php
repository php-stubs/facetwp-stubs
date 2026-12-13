<?php

/**
 * Node visitor for generate-stubs (--visitor=visitor.php).
 *
 * The generator empties function bodies. A function that reads its arguments
 * with func_get_args() declares no parameters, so its stub would accept none:
 * facetwp_display( 'template', 'cars' ) then fails static analysis.
 *
 * Before the body is removed, this adds a variadic parameter (`...$args`) to any
 * function or method whose own body calls func_get_args(), func_get_arg() or
 * func_num_args() and has no variadic parameter yet. PHPStan accepts extra
 * arguments for such functions too when it analyses the real source.
 */

use PhpParser\Node;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use StubsGenerator\NodeVisitor;

return new class extends NodeVisitor {

    public function enterNode(Node $node)
    {
        if (($node instanceof Function_ || $node instanceof ClassMethod)
            && $node->stmts
            && ! $this->hasVariadicParam($node)
            && $this->readsArguments($node->stmts)
        ) {
            $node->params[] = new Param(new Variable($this->freeParamName($node)), null, null, false, true);
        }

        return parent::enterNode($node);
    }

    private function hasVariadicParam(FunctionLike $node): bool
    {
        foreach ($node->getParams() as $param) {
            if ($param->variadic) {
                return true;
            }
        }

        return false;
    }

    /**
     * `args`, or `args2`, `args3`... when a parameter already has that name:
     * a duplicate parameter name makes the whole stubs file invalid PHP.
     */
    private function freeParamName(FunctionLike $node): string
    {
        $taken = [];
        foreach ($node->getParams() as $param) {
            if ($param->var instanceof Variable && is_string($param->var->name)) {
                $taken[] = $param->var->name;
            }
        }

        $name = 'args';
        for ($i = 2; in_array($name, $taken, true); $i++) {
            $name = 'args' . $i;
        }

        return $name;
    }

    /**
     * Whether these statements call func_get_args(), func_get_arg() or
     * func_num_args(), not counting closures, nested functions or classes,
     * which have their own arguments.
     *
     * @param Node[] $stmts
     */
    private function readsArguments(array $stmts): bool
    {
        $finder = new class extends NodeVisitorAbstract {
            private const NAMES = ['func_get_args', 'func_get_arg', 'func_num_args'];

            /** @var bool */
            public $found = false;

            public function enterNode(Node $node)
            {
                if ($node instanceof Closure
                    || $node instanceof ArrowFunction
                    || $node instanceof Function_
                    || $node instanceof ClassLike
                ) {
                    // NodeTraverser:: rather than NodeVisitor::, which php-parser 4 doesn't have.
                    return NodeTraverser::DONT_TRAVERSE_CHILDREN;
                }

                // The full name, so that \Other\func_get_args() doesn't count.
                if ($node instanceof FuncCall
                    && $node->name instanceof Name
                    && in_array(strtolower($node->name->toString()), self::NAMES, true)
                ) {
                    $this->found = true;
                }

                return null;
            }
        };

        $traverser = new NodeTraverser();
        $traverser->addVisitor($finder);
        $traverser->traverse($stmts);

        return $finder->found;
    }
};
