<?php

namespace Sinarajabpour1998\Notifier\Drivers;

use Sinarajabpour1998\Notifier\Traits\SMSTrait;
use Sinarajabpour1998\Notifier\Abstracts\Driver;
use GuzzleHttp\Client;

class Farazsms extends Driver
{
    use SMSTrait;

    public function send($userId, $templateId, $params = [],  $options = [], $template_params = [], $sms_ir_templateId = null)
    {
        $this->setVariables($userId,$templateId,$params,$options,$template_params, $sms_ir_templateId);
        $this->set_sms_template();
        switch ($this->options['method']){
            case 'otp';
            case 'pattern';
                $message_result = $this->send_otp_sms();
                break;
            case 'simple':
                $message_result = $this->send_simple_sms();
                break;
            default:
                throw new \ErrorException("sms 'method' not found.");
        }
        $this->save_sms_log($this->options['method'],$this->template, $this->user->mobile, $message_result['status']);
        // return sms result
        return (object) [
            'status' => $message_result['status'],
            'message' => $message_result['message']
        ];
    }

    protected function send_otp_sms()
    {
        $this->setUser();
        if (!array_key_exists('farazsms_pattern_code', $this->options)){
            throw new \ErrorException("you must have 'farazsms_pattern_code' key in your options");
        }
        $body = [
            'code' => $this->options['farazsms_pattern_code'],
            'attributes' => $this->pattern_attributes(),
            'recipient' => $this->user->mobile,
            'line_number' => $this->getInformation()['line_number'],
            'number_format' => $this->number_format()
        ];
        return $this->post('/ws/v1/sms/pattern', $body);
    }

    protected function send_simple_sms()
    {
        $this->setUser();
        $body = [
            'text' => $this->original_template,
            'recipients' => [$this->user->mobile],
            'line_number' => $this->getInformation()['line_number'],
            'number_format' => $this->number_format()
        ];
        return $this->post('/ws/v1/sms/simple', $body);
    }

    protected function pattern_attributes()
    {
        if (array_key_exists('attributes', $this->options) && is_array($this->options['attributes'])){
            return $this->options['attributes'];
        }
        $attributes = [];
        if (is_array($this->params)){
            for ($param_num = 1; $param_num <= 10; $param_num++){
                if (array_key_exists("param$param_num", $this->params)){
                    $attributes["var$param_num"] = $this->params["param$param_num"];
                }
            }
        }
        return $attributes;
    }

    protected function number_format()
    {
        if (array_key_exists('number_format', $this->options) && $this->options['number_format'] != ''){
            return $this->options['number_format'];
        }
        return 'english';
    }

    protected function post($path, array $body)
    {
        $client = new Client();
        $information = $this->getInformation();
        $api_url = rtrim(isset($information['api_url']) && $information['api_url'] != '' ? $information['api_url'] : 'https://api.farazsms.com', '/');
        $result = $client->post($api_url.$path, [
            'json' => $body,
            'headers' => [
                'Api-Key' => $information['api_key'],
                'Content-Type' => 'application/json',
                'Accept' => 'application/json'
            ],
            'connect_timeout' => 30
        ]);
        return json_decode($result->getBody(), true);
    }

}
