<?php
$source = file_get_contents(__DIR__ . '/../../admin/parents.php');
function parentErrorContractAssert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}
parentErrorContractAssert($source !== false, 'Parent management source must be readable.');
$pdoCatch = strpos($source, '} catch (PDOException $e) {');
$generalCatch = strpos($source, '} catch (Exception $e) {');
parentErrorContractAssert($pdoCatch !== false && $generalCatch !== false && $pdoCatch < $generalCatch, 'PDOException must be caught before Exception because PDOException extends Exception.');
parentErrorContractAssert(strpos($source, "خطای دیتابیس رخ داد. اطلاعات ثبت نشد.") !== false, 'Unexpected database errors must use a generic user-facing message.');
parentErrorContractAssert(strpos($source, "این اطلاعات تکراری است یا اتصال قبلاً ثبت شده است.") !== false, 'Unique and foreign-key conflicts must use a safe generic message.');
echo "Parent management database error handling contract passed." . PHP_EOL;
